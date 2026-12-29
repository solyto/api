<?php

namespace App\Api\Users\Controllers;

use App\Api\ApiResponse;
use App\Api\Users\Exceptions\AlreadyVerifiedException;
use App\Api\Users\Exceptions\EmailUnverifiedException;
use App\Api\Users\Exceptions\InvalidDeletionTokenException;
use App\Api\Users\Exceptions\PersonalAccessTokenRequiredException;
use App\Api\Users\Exceptions\VerificationTokenExpiredException;
use App\Api\Users\Exceptions\VerificationTokenMismatchException;
use App\Api\Users\Exceptions\WidgetTokenConflictException;
use App\Api\Users\Requests\ConfirmAccountDeletionRequest;
use App\Api\Users\Requests\ForgotPasswordRequest;
use App\Api\Users\Requests\LoginRequest;
use App\Api\Users\Requests\RegisterRequest;
use App\Api\Users\Requests\ResendVerificationRequest;
use App\Api\Users\Requests\ResetPasswordRequest;
use App\Api\Users\Requests\VerifyRequest;
use App\Api\Users\Resources\UserResource;
use App\Api\Users\Services\AuthService;
use App\Api\Users\Services\PasswordService;
use App\Api\Users\Services\UserService;
use App\Shared\Enums\AuthPlatformEnum;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AuthController
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly PasswordService $passwordService,
        private readonly UserService $userService,
    ) {}

    /**
     * @OA\Post(
     *     path="/auth/register",
     *     operationId="authRegister",
     *     summary="Register a new user",
     *     tags={"Auth"},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"name","email","password","password_confirmation"},
     *
     *             @OA\Property(property="name", type="string", maxLength=255),
     *             @OA\Property(property="email", type="string", format="email", maxLength=255),
     *             @OA\Property(property="password", type="string"),
     *             @OA\Property(property="password_confirmation", type="string"),
     *             @OA\Property(property="language", type="string", enum={"en","de","fr","es","it","ru","pl"}),
     *             @OA\Property(property="platform", type="string", enum={"web","mobile","desktop"}, nullable=true, description="Client platform the verification email links to; defaults to web.")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="User registered successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items())
     *         )
     *     )
     * )
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $this->authService->register($request->validated());

        return ApiResponse::success([], 'User registered successfully.', 201);
    }

    /**
     * @OA\Post(
     *     path="/auth/login",
     *     operationId="authLogin",
     *     summary="Login user",
     *     tags={"Auth"},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"email","password"},
     *
     *             @OA\Property(property="email", type="string", format="email"),
     *             @OA\Property(property="password", type="string"),
     *             @OA\Property(property="platform", type="string", enum={"web","mobile","desktop"}, nullable=true, description="Client platform; picks the kind of token issued, defaults to web.")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Login successful",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="user", ref="#/components/schemas/User"),
     *                 @OA\Property(property="token", type="string"),
     *                 @OA\Property(property="token_type", type="string")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated; errors contains email_unverified when the credentials are correct but the email is not verified", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function login(LoginRequest $request): JsonResponse
    {
        try {
            $user = $request->authenticate();
        } catch (EmailUnverifiedException) {
            return ApiResponse::error('Please verify your email address first.', 401, ['email_unverified']);
        } catch (ValidationException $e) {
            report($e);
            return ApiResponse::unauthorized();
        }

        $platform = AuthPlatformEnum::tryFrom($request->input('platform') ?? '') ?? AuthPlatformEnum::WEB;
        $tokenData = $this->authService->createToken($user, $platform);

        return ApiResponse::success(
            array_merge(['user' => new UserResource($user)], $tokenData),
            'Login successful.'
        );
    }

    /**
     * @OA\Post(
     *     path="/auth/logout",
     *     operationId="authLogout",
     *     summary="Logout user",
     *     tags={"Auth"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Logout successful",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     )
     * )
     */
    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return ApiResponse::success(null, 'Logout successful.');
    }

    /**
     * @OA\Post(
     *     path="/auth/logout-all",
     *     operationId="authLogoutAll",
     *     summary="Logout from all devices",
     *     tags={"Auth"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Logged out from all devices",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     )
     * )
     */
    public function logoutAll(Request $request): JsonResponse
    {
        $this->authService->logoutAll($request->user());

        return ApiResponse::success(null, 'Logged out from all devices.');
    }

    /**
     * @OA\Post(
     *     path="/auth/refresh",
     *     operationId="authRefresh",
     *     summary="Refresh authentication token",
     *     tags={"Auth"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Token refreshed successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="user", ref="#/components/schemas/User"),
     *                 @OA\Property(property="token", type="string"),
     *                 @OA\Property(property="token_type", type="string")
     *             )
     *         )
     *     )
     * )
     */
    public function refresh(Request $request): JsonResponse
    {
        $user = $request->user();
        $tokenData = $this->authService->refreshToken($user);

        return ApiResponse::success(
            array_merge(['user' => new UserResource($user)], $tokenData),
            'Token refreshed sucessfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/auth/widget-token",
     *     operationId="authWidgetToken",
     *     summary="Issue a widget token bound to the current session",
     *     description="Replaces the session's previous widget token. Valid only on widgets.* routes, shares the session's expiry and is revoked with it.",
     *     tags={"Auth"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=201,
     *         description="Widget token issued",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="token", type="string"),
     *                 @OA\Property(property="token_type", type="string"),
     *                 @OA\Property(property="token_expires_at", type="string", format="date-time", nullable=true)
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Forbidden - personal_access_token_required (cookie sessions cannot issue widget tokens)", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=409, description="Conflict - widget_token_conflict (a concurrent request issued one; retry)", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=429, description="Too many requests - errors: [too_many_requests], meta.retry_after in seconds", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function widgetToken(Request $request): JsonResponse
    {
        try {
            $tokenData = $this->authService->createWidgetToken($request->user());
        } catch (PersonalAccessTokenRequiredException) {
            return ApiResponse::error('A widget token can only be issued from a token session.', 403, ['personal_access_token_required']);
        } catch (WidgetTokenConflictException) {
            return ApiResponse::error('A widget token was issued concurrently. Please retry.', 409, ['widget_token_conflict']);
        }

        return ApiResponse::success($tokenData, 'Widget token issued.', 201);
    }

    /**
     * @OA\Post(
     *     path="/auth/verify",
     *     operationId="authVerify",
     *     summary="Verify user email",
     *     tags={"Auth"},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"user_id","token"},
     *
     *             @OA\Property(property="user_id", type="string"),
     *             @OA\Property(property="token", type="string")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="User verified successfully",
     *
     *         @OA\JsonContent(ref="#/components/schemas/SuccessResponse")
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated - already_verified, token_mismatch, token_expired", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function verify(VerifyRequest $request): JsonResponse
    {
        // The three known outcomes are part of the flow (e.g. a link opened twice); only anything else is reported.
        try {
            $result = $this->authService->verify($request->validated());
        } catch (AlreadyVerifiedException) {
            return ApiResponse::error('Account already verified', 401, ['already_verified']);
        } catch (VerificationTokenMismatchException) {
            return ApiResponse::error('No such verification token', 401, ['token_mismatch']);
        } catch (VerificationTokenExpiredException) {
            return ApiResponse::error('Verification token has expired', 401, ['token_expired']);
        } catch (\RuntimeException $e) {
            report($e);

            return ApiResponse::error('Provided data do not match any user.', 401);
        }

        if (! $result) {
            return ApiResponse::error('Provided data do not match any user.', 401);
        }

        return ApiResponse::success([], 'User successfully confirmed.', 201);
    }

    /**
     * @OA\Get(
     *     path="/auth/tokens",
     *     operationId="authTokens",
     *     summary="List user tokens",
     *     tags={"Auth"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Tokens retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="name", type="string"),
     *                 @OA\Property(property="last_used_at", type="string", format="date-time", nullable=true),
     *                 @OA\Property(property="created_at", type="string", format="date-time")
     *             ))
     *         )
     *     )
     * )
     */
    public function tokens(Request $request): JsonResponse
    {
        $tokens = $this->authService->listTokens($request->user());

        return ApiResponse::success($tokens, 'Tokens retrieved successfully.');
    }

    /**
     * @OA\Post(
     *     path="/auth/revoke-token",
     *     operationId="authRevokeToken",
     *     summary="Revoke a token",
     *     tags={"Auth"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"token_id"},
     *
     *             @OA\Property(property="token_id", type="integer")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Token revoked successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Token not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function revokeToken(Request $request): JsonResponse
    {
        try {
            $result = $this->authService->revokeToken($request->user(), (int) $request->input('token_id'));
        } catch (\RuntimeException $e) {
            report($e);
            return ApiResponse::error($e->getMessage(), 400);
        }

        if ($result === null) {
            return ApiResponse::notFound('Token not found');
        }

        return ApiResponse::success(null, 'Token revoked successfully');
    }

    /**
     * @OA\Post(
     *     path="/auth/resend-verification",
     *     operationId="authResendVerification",
     *     summary="Send a new verification mail to an unverified account",
     *     tags={"Auth"},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"email"},
     *
     *             @OA\Property(property="email", type="string", format="email"),
     *             @OA\Property(property="platform", type="string", enum={"web","mobile","desktop"}, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Generic response, whether or not the account exists or is already verified",
     *
     *         @OA\JsonContent(ref="#/components/schemas/SuccessResponse")
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=429, description="Too many requests", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function resendVerification(ResendVerificationRequest $request): JsonResponse
    {
        $this->authService->resendVerification($request->validated('email'), $request->validated('platform'));

        return ApiResponse::success(null, 'If an unverified account exists for this email, a new verification link has been sent.');
    }

    /**
     * @OA\Post(
     *     path="/auth/forgot-password",
     *     operationId="authForgotPassword",
     *     summary="Send a password reset mail",
     *     tags={"Auth"},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"email"},
     *
     *             @OA\Property(property="email", type="string", format="email", maxLength=255),
     *             @OA\Property(property="platform", type="string", enum={"web","mobile","desktop"}, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Generic response, whether or not the account exists",
     *
     *         @OA\JsonContent(ref="#/components/schemas/SuccessResponse")
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=429, description="Too many requests", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $this->passwordService->requestReset($request->validated('email'), $request->validated('platform'));

        return ApiResponse::success(null, 'If an account exists for this email, a password reset link has been sent.');
    }

    /**
     * @OA\Post(
     *     path="/auth/reset-password",
     *     operationId="authResetPassword",
     *     summary="Set a new password with the token from the reset mail",
     *     tags={"Auth"},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"token","email","password","password_confirmation"},
     *
     *             @OA\Property(property="token", type="string"),
     *             @OA\Property(property="email", type="string", format="email"),
     *             @OA\Property(property="password", type="string"),
     *             @OA\Property(property="password_confirmation", type="string")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Password reset; all tokens of the account are revoked",
     *
     *         @OA\JsonContent(ref="#/components/schemas/SuccessResponse")
     *     ),
     *
     *     @OA\Response(response=401, description="Invalid reset token; errors contains invalid_token", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=429, description="Too many requests", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        try {
            $this->passwordService->resetPassword(
                $request->validated('token'),
                $request->validated('email'),
                $request->validated('password'),
            );
        } catch (\RuntimeException $e) {
            return ApiResponse::error('This reset link is invalid.', 401, ['invalid_token']);
        }

        return ApiResponse::success(null, 'Password reset successfully. You can now log in.');
    }

    /**
     * @OA\Post(
     *     path="/auth/confirm-account-deletion",
     *     operationId="authConfirmAccountDeletion",
     *     summary="Permanently delete an account with the token from the deletion confirmation mail",
     *     tags={"Auth"},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"token","email"},
     *
     *             @OA\Property(property="token", type="string"),
     *             @OA\Property(property="email", type="string", format="email")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Account deleted",
     *
     *         @OA\JsonContent(ref="#/components/schemas/SuccessResponse")
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated - invalid_token (unknown, expired or already used)", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=429, description="Too many requests - errors: [too_many_requests], meta.retry_after in seconds", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function confirmAccountDeletion(ConfirmAccountDeletionRequest $request): JsonResponse
    {
        try {
            $this->userService->confirmDeletion($request->validated('token'), $request->validated('email'));
        } catch (InvalidDeletionTokenException $e) {
            return ApiResponse::error('This deletion link is invalid or has expired.', 401, ['invalid_token']);
        }

        return ApiResponse::success(null, 'Your account has been deleted.');
    }
}
