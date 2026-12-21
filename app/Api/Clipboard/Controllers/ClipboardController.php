<?php

namespace App\Api\Clipboard\Controllers;

use App\Api\ApiResponse;
use App\Api\Clipboard\Models\Clipboard;
use App\Api\Clipboard\Requests\StoreClipboardFileRequest;
use App\Api\Clipboard\Requests\StoreClipboardImageRequest;
use App\Api\Clipboard\Requests\StoreClipboardRequest;
use App\Api\Clipboard\Resources\ClipboardResource;
use App\Api\Clipboard\Services\ClipboardService;
use App\Api\HandlesApiAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ClipboardController
{
    use HandlesApiAuth;

    // Stored files are user uploads: the browser must neither guess their type nor run anything in them.
    private const array SANDBOX_HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'; sandbox",
    ];

    public function __construct(private readonly ClipboardService $clipboardService) {}

    /**
     * @OA\Get(
     *     path="/clipboard",
     *     operationId="clipboardList",
     *     summary="List clipboard entries",
     *     description="Returns the user's clipboard entries (text, images and, with include_files, files), newest first. Image and file contents are fetched separately.",
     *     tags={"Clipboard"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="include_files",
     *         in="query",
     *         required=false,
     *         description="true to include entries of type file; older clients do not know that type.",
     *
     *         @OA\Schema(type="boolean")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Clipboards retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Clipboard"))
     *         )
     *     )
     * )
     */
    public function list(Request $request): JsonResponse
    {
        return ApiResponse::success(
            ClipboardResource::collection($this->clipboardService->list($request->user(), $request->boolean('include_files'))),
            'Clipboards retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/clipboard",
     *     operationId="clipboardStore",
     *     summary="Add text to the clipboard",
     *     description="Saves a text snippet to the user's clipboard, where all their devices can see it.",
     *     tags={"Clipboard"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="content", description="The text.", type="string", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Clipboard created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Clipboard")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Validation error"
     *     )
     * )
     */
    public function store(StoreClipboardRequest $request): JsonResponse
    {
        $clipboard = $this->clipboardService->store($request->user(), $request->validated());

        return ApiResponse::success(
            new ClipboardResource($clipboard),
            'Clipboard created successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/clipboard/image",
     *     operationId="clipboardStoreImage",
     *     tags={"Clipboard"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *
     *             @OA\Schema(
     *                 required={"image"},
     *
     *                 @OA\Property(property="image", type="string", format="binary")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Clipboard image saved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Clipboard")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Failed to save clipboard image"
     *     )
     * )
     */
    public function storeImage(StoreClipboardImageRequest $request): JsonResponse
    {
        $clipboard = $this->clipboardService->storeImage($request->user(), $request->file('image'));

        if (! $clipboard) {
            return ApiResponse::error('Failed to save clipboard image.', 422);
        }

        return ApiResponse::success(
            new ClipboardResource($clipboard),
            'Clipboard image saved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/clipboard/{clipboard}/image",
     *     operationId="clipboardGetImage",
     *     summary="Download a clipboard image",
     *     description="Returns the image of an image entry as a file.",
     *     tags={"Clipboard"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="clipboard", description="A clipboard entry id from clipboardList.",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Image file returned",
     *         @OA\MediaType(mediaType="image/*")
     *     ),
     *     @OA\Response(
     *         response=403,
     *         description="Unauthorized"
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="No image found"
     *     )
     * )
     */
    public function getImage(Request $request, Clipboard $clipboard): BinaryFileResponse|JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $clipboard), 403);

        $path = $this->clipboardService->getImagePath($request->user()->id, $clipboard);

        if (! $path) {
            return ApiResponse::error('No image found.', 404);
        }

        return response()->file($path, self::SANDBOX_HEADERS);
    }

    // Apps up to 1.1.3 load clipboard images from the public storage URL ({user}/clipboard/{file}).
    // Only images: file entries came with 1.1.4, whose apps use GET clipboard/{id}/file.
    public function legacyImage(string $user, string $file): BinaryFileResponse
    {
        $path = $this->clipboardService->getLegacyImagePath($user.'/clipboard/'.$file);
        abort_if($path === null, 404);

        return response()->file($path, self::SANDBOX_HEADERS + ['Cache-Control' => 'private, max-age=86400']);
    }

    /**
     * @OA\Post(
     *     path="/clipboard/file",
     *     operationId="clipboardStoreFile",
     *     tags={"Clipboard"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *
     *             @OA\Schema(
     *                 required={"file"},
     *
     *                 @OA\Property(property="file", type="string", format="binary", description="pdf, txt, md, csv, doc, docx, ppt, pptx, xls or xlsx")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Clipboard file saved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Clipboard")
     *         )
     *     ),
     *
     *     @OA\Response(response=413, description="File too large", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=429, description="Daily file limit reached", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function storeFile(StoreClipboardFileRequest $request): JsonResponse
    {
        return ApiResponse::success(
            new ClipboardResource($this->clipboardService->storeFile($request->user(), $request->file('file'))),
            'Clipboard file saved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/clipboard/{clipboard}/file",
     *     operationId="clipboardGetFile",
     *     summary="Download a clipboard file",
     *     description="Returns the file of a file entry as a download.",
     *     tags={"Clipboard"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="clipboard", description="A clipboard entry id from clipboardList.",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(response=200, description="File returned as attachment", @OA\MediaType(mediaType="application/octet-stream")),
     *     @OA\Response(response=403, description="Unauthorized"),
     *     @OA\Response(response=404, description="No file found")
     * )
     */
    public function getFile(Request $request, Clipboard $clipboard): BinaryFileResponse|JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $clipboard), 403);

        $path = $this->clipboardService->getFilePath($clipboard);

        if (! $path) {
            return ApiResponse::error('No file found.', 404);
        }

        return response()->download($path, $clipboard->file_name, ['Content-Type' => $clipboard->mime_type] + self::SANDBOX_HEADERS);
    }

    /**
     * @OA\Delete(
     *     path="/clipboard/{clipboard}",
     *     operationId="clipboardDestroy",
     *     summary="Delete a clipboard entry",
     *     description="Deletes a clipboard entry and its image or file permanently.",
     *     tags={"Clipboard"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="clipboard", description="A clipboard entry id from clipboardList.",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Clipboard entry deleted successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=403,
     *         description="Unauthorized"
     *     )
     * )
     */
    public function destroy(Request $request, Clipboard $clipboard): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $clipboard), 403);

        $this->clipboardService->destroy($request->user(), $clipboard);

        return ApiResponse::success(null, 'Clipboard entry deleted successfully.');
    }
}
