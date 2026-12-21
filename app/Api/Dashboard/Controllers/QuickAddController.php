<?php

namespace App\Api\Dashboard\Controllers;

use App\Api\ApiResponse;
use App\Api\Dashboard\Enums\QuickAddContentType;
use App\Api\Dashboard\Requests\CommitRequest;
use App\Api\Dashboard\Requests\DetectRequest;
use App\Api\Dashboard\Resources\QuickAddResource;
use App\Shared\Services\QuickAddService;
use App\Api\HandlesApiAuth;
use Illuminate\Http\JsonResponse;

class QuickAddController
{
    use HandlesApiAuth;

    public function __construct(private readonly QuickAddService $quickAddService) {}

    /**
     * @OA\Post(
     *     path="/dashboard/quick-add/detect",
     *     operationId="dashboardQuickAddDetect",
     *     summary="Guess what a quick-add text is",
     *     description="Classifies one line of text or a URL (todo, note, album, book, movie, game, recipe, link, ...) and returns the guess with a confidence. It saves nothing; pass the result to dashboardQuickAddCommit.",
     *     tags={"Dashboard"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"content"},
     *
     *             @OA\Property(property="content", type="string", maxLength=2048, description="What the user typed or pasted: free text or a URL.")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Content detected successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/QuickAddDetection")
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function detect(DetectRequest $request): JsonResponse
    {
        $result = $this->quickAddService->detect($request->validated('content'));

        return ApiResponse::success(
            new QuickAddResource($result),
            'Content detected successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/dashboard/quick-add/commit",
     *     operationId="dashboardQuickAddCommit",
     *     summary="Save a quick-add text as the given type",
     *     description="Creates an entry of content_type from the text or URL: a todo (title shortcuts are parsed as in todoStore), a note, a clipboard text, a library entry looked up from a music, book, movie, game or recipe URL, a saved link, a plant, a quote or a feed subscription. Use dashboardQuickAddDetect first when the type is unclear.",
     *     tags={"Dashboard"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"content","content_type"},
     *
     *             @OA\Property(property="content", type="string", maxLength=2048, description="The text or URL, usually the content from dashboardQuickAddDetect."),
     *             @OA\Property(property="content_type", type="string", enum={"music","books","movies","games","links","recipes","plants","quotes","todo","note","feed","clipboard"}, description="What to create, usually the content_type from dashboardQuickAddDetect."),
     *             @OA\Property(property="metadata", type="object", nullable=true, description="Optional overrides: title (todo, note, link, feed), quote, author and source (quotes), name (plants), content (clipboard).")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Content added successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="object", nullable=true, description="The created entry, in the shape of its module; null when a URL could not be looked up")
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function commit(CommitRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $result = $this->quickAddService->commit(
            $request->user(),
            $validated['content'],
            QuickAddContentType::from($validated['content_type']),
            $validated['metadata'] ?? null,
        );

        return ApiResponse::success($result, 'Content added successfully.');
    }
}
