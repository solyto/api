<?php

namespace App\Api\Libraries\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\Libraries\Models\LibraryPlant;
use App\Api\Libraries\Requests\Plants\StoreLibraryPlantRequest;
use App\Api\Libraries\Requests\Plants\UpdateLibraryPlantRequest;
use App\Api\Libraries\Requests\Plants\UploadLibraryPlantCoverRequest;
use App\Api\Libraries\Resources\LibraryPlantResource;
use App\Api\Libraries\Services\LibraryPlantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LibraryPlantController
{
    use HandlesApiAuth;

    public function __construct(private readonly LibraryPlantService $libraryPlantService) {}

    /**
     * @OA\Get(
     *     path="/libraries/plants",
     *     operationId="libraryPlantIndex",
     *     summary="List plants",
     *     description="Returns all plants in the user's library, sorted by name.",
     *     tags={"Libraries - Plants"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Plants retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/LibraryPlant"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            LibraryPlantResource::collection($this->libraryPlantService->list($request->user())),
            'Plants retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/libraries/plants/{plant}",
     *     operationId="libraryPlantShow",
     *     summary="Get a plant",
     *     description="Returns one plant from the user's library.",
     *     tags={"Libraries - Plants"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="plant",
     *         in="path",
     *         required=true,
     *         description="A plant id from libraryPlantIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Plant retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryPlant")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Plant not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function show(Request $request, LibraryPlant $plant): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $plant), 403);

        return ApiResponse::success(new LibraryPlantResource($plant), 'Plant retrieved successfully.');
    }

    /**
     * @OA\Post(
     *     path="/libraries/plants",
     *     operationId="libraryPlantStore",
     *     summary="Add a plant",
     *     description="Adds a plant to the user's library.",
     *     tags={"Libraries - Plants"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="name", description="Common name.", type="string", maxLength=255),
     *             @OA\Property(property="latin_name", description="Botanical name.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="location", description="indoor, outdoor or both.", type="string", enum={"indoor", "outdoor", "both"}, nullable=true),
     *             @OA\Property(property="sunlight", description="full_sun, partial_sun, indirect or shade.", type="string", enum={"full_sun", "partial_sun", "indirect", "shade"}, nullable=true),
     *             @OA\Property(property="current_size", description="Current size, free text, e.g. 40 cm.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="max_size", description="Expected maximum size, free text.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="acquired_at", description="Date acquired, YYYY-MM-DD.", type="string", format="date", nullable=true),
     *             @OA\Property(property="winter_hardy", description="Whether it survives frost.", type="boolean", nullable=true),
     *             @OA\Property(property="instructions", description="Care instructions.", type="string", nullable=true),
     *             @OA\Property(property="cover_path", description="URL of a photo; it is downloaded and stored by solyto.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="link", description="URL of a page about the plant.", type="string", format="uri", maxLength=255, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Plant created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryPlant")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function store(StoreLibraryPlantRequest $request): JsonResponse
    {
        $plant = $this->libraryPlantService->create($request->user(), $request->validated());

        return ApiResponse::success(new LibraryPlantResource($plant), 'Plant created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/libraries/plants/{plant}",
     *     operationId="libraryPlantUpdate",
     *     summary="Update a plant",
     *     description="Changes only the fields sent.",
     *     tags={"Libraries - Plants"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="plant",
     *         in="path",
     *         required=true,
     *         description="A plant id from libraryPlantIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="name", description="Common name.", type="string", maxLength=255),
     *             @OA\Property(property="latin_name", description="Botanical name.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="location", description="indoor, outdoor or both.", type="string", enum={"indoor", "outdoor", "both"}, nullable=true),
     *             @OA\Property(property="sunlight", description="full_sun, partial_sun, indirect or shade.", type="string", enum={"full_sun", "partial_sun", "indirect", "shade"}, nullable=true),
     *             @OA\Property(property="current_size", description="Current size, free text, e.g. 40 cm.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="max_size", description="Expected maximum size, free text.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="acquired_at", description="Date acquired, YYYY-MM-DD.", type="string", format="date", nullable=true),
     *             @OA\Property(property="winter_hardy", description="Whether it survives frost.", type="boolean", nullable=true),
     *             @OA\Property(property="instructions", description="Care instructions.", type="string", nullable=true),
     *             @OA\Property(property="cover_path", description="URL of a photo; it is downloaded and stored by solyto.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="link", description="URL of a page about the plant.", type="string", format="uri", maxLength=255, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Plant updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryPlant")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(UpdateLibraryPlantRequest $request, LibraryPlant $plant): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $plant), 403);

        $plant = $this->libraryPlantService->update($plant, $request->validated());

        return ApiResponse::success(new LibraryPlantResource($plant), 'Plant updated successfully.');
    }

    /**
     * @OA\Post(
     *     path="/libraries/plants/{plant}/cover",
     *     operationId="libraryPlantCoverUpload",
     *     tags={"Libraries - Plants"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="plant",
     *         in="path",
     *         required=true,
     *         description="Plant ID",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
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
     *                 @OA\Property(property="file", type="string", format="binary", description="jpg, jpeg, png, gif or webp, max 1 MB")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Cover uploaded successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryPlant")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function uploadCover(UploadLibraryPlantCoverRequest $request, LibraryPlant $plant): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $plant), 403);

        $plant = $this->libraryPlantService->uploadCover($plant, $request->file('file'));

        if (!$plant) {
            return ApiResponse::error('Failed to upload cover.', 422);
        }

        return ApiResponse::success(new LibraryPlantResource($plant), 'Cover uploaded successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/libraries/plants/{plant}",
     *     operationId="libraryPlantDestroy",
     *     summary="Delete a plant",
     *     description="Removes a plant from the user's library permanently.",
     *     tags={"Libraries - Plants"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="plant",
     *         in="path",
     *         required=true,
     *         description="A plant id from libraryPlantIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Plant deleted successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function destroy(Request $request, LibraryPlant $plant): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $plant), 403);

        $this->libraryPlantService->destroy($plant);

        return ApiResponse::success(null, 'Plant deleted successfully.');
    }
}
