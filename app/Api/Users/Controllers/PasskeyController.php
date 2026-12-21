<?php

namespace App\Api\Users\Controllers;

use App\Api\ApiResponse;
use App\Api\Users\Models\Passkey;
use App\Api\Users\Requests\PasskeyAuthenticateRequest;
use App\Api\Users\Requests\PasskeyRegisterRequest;
use App\Api\Users\Resources\UserResource;
use App\Api\Users\Services\PasskeyService;
use App\Shared\Enums\AuthPlatformEnum;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PasskeyController
{
    public function __construct(private readonly PasskeyService $passkeyService) {}

    /**
     * @OA\Post(
     *     path="/auth/passkey/authenticate-options",
     *     operationId="authPasskeyAuthenticationOptions",
     *     summary="Get WebAuthn options to sign in with a passkey",
     *     tags={"Auth"},
     *
     *     @OA\Response(
     *         response=200,
     *         description="PublicKeyCredentialRequestOptions for the browser",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="challenge", type="string", description="base64url"),
     *                 @OA\Property(property="rpId", type="string"),
     *                 @OA\Property(property="allowCredentials", type="array", @OA\Items(type="object")),
     *                 @OA\Property(property="userVerification", type="string"),
     *                 @OA\Property(property="timeout", type="integer")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=429, description="Too many requests", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function authenticationOptions(Request $request): JsonResponse
    {
        $options = $this->passkeyService->authenticationOptions($request->ip());
        return ApiResponse::success($options, 'Authentication options generated.');
    }

    /**
     * @OA\Post(
     *     path="/auth/passkey/authenticate",
     *     operationId="authPasskeyAuthenticate",
     *     summary="Sign in with a passkey",
     *     tags={"Auth"},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"response"},
     *
     *             @OA\Property(property="response", type="object", description="AuthenticationResponseJSON from the browser",
     *                 required={"id","response"},
     *                 @OA\Property(property="id", type="string"),
     *                 @OA\Property(property="rawId", type="string"),
     *                 @OA\Property(property="response", type="object",
     *                     required={"clientDataJSON","authenticatorData","signature"},
     *                     @OA\Property(property="clientDataJSON", type="string"),
     *                     @OA\Property(property="authenticatorData", type="string"),
     *                     @OA\Property(property="signature", type="string")
     *                 )
     *             ),
     *             @OA\Property(property="platform", type="string", enum={"web","mobile","desktop"}, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Signed in successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="user", ref="#/components/schemas/User"),
     *                 @OA\Property(property="token", type="string"),
     *                 @OA\Property(property="token_type", type="string"),
     *                 @OA\Property(property="token_expires_at", type="string", format="date-time")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Authentication failed", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=429, description="Too many requests", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function authenticate(PasskeyAuthenticateRequest $request): JsonResponse
    {
        try {
            $platform = AuthPlatformEnum::tryFrom($request->input('platform') ?? '') ?? AuthPlatformEnum::WEB;
            // The service takes the WebAuthn credential itself (id, rawId, response.*), not the request body.
            $result = $this->passkeyService->authenticate(
                $request->validated('response'),
                $request->ip(),
                $platform
            );
        } catch (\RuntimeException $e) {
            return ApiResponse::error('Authentication failed.', 401);
        }

        return ApiResponse::success(
            array_merge(['user' => new UserResource($result['user'])], $result['token_data']),
            'Signed in successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/auth/passkeys/register-options",
     *     operationId="authPasskeyRegisterOptions",
     *     summary="Get WebAuthn options to register a passkey",
     *     tags={"Auth"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="PublicKeyCredentialCreationOptions for the browser",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="rp", type="object",
     *                     @OA\Property(property="name", type="string"),
     *                     @OA\Property(property="id", type="string")
     *                 ),
     *                 @OA\Property(property="user", type="object",
     *                     @OA\Property(property="id", type="string", description="base64url"),
     *                     @OA\Property(property="name", type="string"),
     *                     @OA\Property(property="displayName", type="string")
     *                 ),
     *                 @OA\Property(property="challenge", type="string", description="base64url"),
     *                 @OA\Property(property="pubKeyCredParams", type="array", @OA\Items(type="object",
     *                     @OA\Property(property="type", type="string"),
     *                     @OA\Property(property="alg", type="integer")
     *                 )),
     *                 @OA\Property(property="authenticatorSelection", type="object",
     *                     @OA\Property(property="residentKey", type="string"),
     *                     @OA\Property(property="userVerification", type="string")
     *                 ),
     *                 @OA\Property(property="attestation", type="string"),
     *                 @OA\Property(property="timeout", type="integer"),
     *                 @OA\Property(property="excludeCredentials", type="array", @OA\Items(type="object",
     *                     @OA\Property(property="type", type="string"),
     *                     @OA\Property(property="id", type="string")
     *                 ))
     *             )
     *         )
     *     )
     * )
     */
    public function registerOptions(Request $request): JsonResponse
    {
        $user = $request->user()->load('passkeys');
        $options = $this->passkeyService->registrationOptions($user);
        return ApiResponse::success($options, 'Registration options generated.');
    }

    /**
     * @OA\Post(
     *     path="/auth/passkeys/register",
     *     operationId="authPasskeyRegister",
     *     summary="Register a passkey",
     *     tags={"Auth"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"response"},
     *
     *             @OA\Property(property="response", type="object", description="RegistrationResponseJSON from the browser",
     *                 required={"response"},
     *                 @OA\Property(property="response", type="object",
     *                     required={"clientDataJSON","attestationObject"},
     *                     @OA\Property(property="clientDataJSON", type="string"),
     *                     @OA\Property(property="attestationObject", type="string"),
     *                     @OA\Property(property="transports", type="array", nullable=true, @OA\Items(type="string"))
     *                 )
     *             ),
     *             @OA\Property(property="name", type="string", maxLength=50)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Passkey registered successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="id", type="string", format="uuid"),
     *                 @OA\Property(property="name", type="string"),
     *                 @OA\Property(property="created_at", type="string", format="date-time"),
     *                 @OA\Property(property="last_used_at", type="string", format="date-time", nullable=true),
     *                 @OA\Property(property="transports", type="array", nullable=true, @OA\Items(type="string"))
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error, or the credential was rejected", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function register(PasskeyRegisterRequest $request): JsonResponse
    {
        try {
            $passkey = $this->passkeyService->register(
                $request->user(),
                $request->validated('response'),
                $request->validated('name') ?? 'Passkey'
            );
        } catch (\RuntimeException $e) {
            return ApiResponse::error('Registration failed.', 422);
        }

        return ApiResponse::success([
            'id'           => $passkey->id,
            'name'         => $passkey->name,
            'created_at'   => $passkey->created_at,
            'last_used_at' => $passkey->last_used_at,
            'transports'   => $passkey->transports,
        ], 'Passkey registered successfully.');
    }

    /**
     * @OA\Get(
     *     path="/auth/passkeys",
     *     operationId="authPasskeyIndex",
     *     summary="List passkeys",
     *     tags={"Auth"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Passkeys, newest first",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(type="object",
     *                 @OA\Property(property="id", type="string", format="uuid"),
     *                 @OA\Property(property="name", type="string"),
     *                 @OA\Property(property="created_at", type="string", format="date-time"),
     *                 @OA\Property(property="last_used_at", type="string", format="date-time", nullable=true),
     *                 @OA\Property(property="transports", type="array", nullable=true, @OA\Items(type="string"))
     *             ))
     *         )
     *     )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        $passkeys = $request->user()->passkeys()->orderBy('created_at', 'desc')->get()->map(fn (Passkey $p) => [
            'id'           => $p->id,
            'name'         => $p->name,
            'created_at'   => $p->created_at,
            'last_used_at' => $p->last_used_at,
            'transports'   => $p->transports,
        ]);

        return ApiResponse::success($passkeys);
    }

    /**
     * @OA\Put(
     *     path="/auth/passkeys/{passkey}",
     *     operationId="authPasskeyUpdate",
     *     summary="Rename a passkey",
     *     tags={"Auth"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="passkey",
     *         in="path",
     *         required=true,
     *         description="Passkey ID",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"name"},
     *
     *             @OA\Property(property="name", type="string", maxLength=50)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Passkey renamed",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="id", type="string", format="uuid"),
     *                 @OA\Property(property="name", type="string"),
     *                 @OA\Property(property="created_at", type="string", format="date-time"),
     *                 @OA\Property(property="last_used_at", type="string", format="date-time", nullable=true),
     *                 @OA\Property(property="transports", type="array", nullable=true, @OA\Items(type="string"))
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Passkey not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(Request $request, Passkey $passkey): JsonResponse
    {
        if ($passkey->user_id !== $request->user()->id) {
            return ApiResponse::forbidden('You do not own this passkey.');
        }

        $request->validate(['name' => 'required|string|max:50']);
        $passkey->update(['name' => $request->input('name')]);

        return ApiResponse::success([
            'id'           => $passkey->id,
            'name'         => $passkey->name,
            'created_at'   => $passkey->created_at,
            'last_used_at' => $passkey->last_used_at,
            'transports'   => $passkey->transports,
        ], 'Passkey renamed.');
    }

    /**
     * @OA\Delete(
     *     path="/auth/passkeys/{passkey}",
     *     operationId="authPasskeyDestroy",
     *     summary="Delete a passkey",
     *     tags={"Auth"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="passkey",
     *         in="path",
     *         required=true,
     *         description="Passkey ID",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Passkey deleted",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Passkey not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function destroy(Request $request, Passkey $passkey): JsonResponse
    {
        if ($passkey->user_id !== $request->user()->id) {
            return ApiResponse::forbidden('You do not own this passkey.');
        }

        $passkey->delete();

        return ApiResponse::success(null, 'Passkey deleted.');
    }
}
