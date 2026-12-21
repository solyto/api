<?php

namespace App\Api\Libraries\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\Libraries\Enums\RecipeServiceEnum;
use App\Api\Libraries\Models\LibraryRecipe;
use App\Api\Libraries\Requests\Recipes\StoreLibraryRecipeRequest;
use App\Api\Libraries\Requests\Recipes\UpdateLibraryRecipeRequest;
use App\Api\Libraries\Resources\LibraryRecipeResource;
use App\Api\Libraries\Resources\RecipeReleaseResource;
use App\Api\Libraries\Services\LibraryRecipeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LibraryRecipeController
{
    use HandlesApiAuth;

    public function __construct(private readonly LibraryRecipeService $libraryRecipeService) {}

    /**
     * @OA\Get(
     *     path="/libraries/recipes",
     *     operationId="libraryRecipeIndex",
     *     summary="List recipes",
     *     description="Returns all of the user's saved recipes, sorted by title. There is no search or paging; filter the result yourself.",
     *     tags={"Libraries - Recipes"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Recipes retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/LibraryRecipe"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            LibraryRecipeResource::collection($this->libraryRecipeService->list($request->user())),
            'Recipes retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/libraries/recipes/{recipe}",
     *     operationId="libraryRecipeShow",
     *     summary="Get a recipe",
     *     description="Returns one recipe from the user's library.",
     *     tags={"Libraries - Recipes"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="recipe",
     *         in="path",
     *         required=true,
     *         description="A recipe id from libraryRecipeIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Recipe retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryRecipe")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Recipe not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function show(Request $request, LibraryRecipe $recipe): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $recipe), 403);

        return ApiResponse::success(new LibraryRecipeResource($recipe), 'Recipe retrieved successfully.');
    }

    /**
     * @OA\Post(
     *     path="/libraries/recipes",
     *     operationId="libraryRecipeStore",
     *     summary="Add a recipe",
     *     description="Adds a recipe to the user's library.",
     *     tags={"Libraries - Recipes"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"title"},
     *
     *             @OA\Property(property="title", description="Recipe name.", type="string", maxLength=255),
     *             @OA\Property(property="rating", description="Rating from 1 to 5.", type="integer", minimum=1, maximum=5, nullable=true),
     *             @OA\Property(property="calories", description="Calories.", type="integer", minimum=0, nullable=true),
     *             @OA\Property(property="time_to_make", description="Preparation time in minutes.", type="integer", nullable=true),
     *             @OA\Property(property="servings", description="Number of servings.", type="integer", minimum=1, nullable=true),
     *             @OA\Property(property="cover_path", description="URL of a photo; it is downloaded and stored by solyto.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="link", description="URL of the original recipe.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="description", description="Short description.", type="string", nullable=true),
     *             @OA\Property(property="ingredients", description="Ingredients, each with name, amount (a number) and unit.", type="array", nullable=true, @OA\Items(@OA\Property(property="name", type="string"), @OA\Property(property="amount", type="number", nullable=true), @OA\Property(property="unit", type="string", nullable=true))),
     *             @OA\Property(property="steps", description="Preparation steps as strings, in order.", type="array", nullable=true, @OA\Items(type="string")),
     *             @OA\Property(property="type", description="breakfast, lunch, dinner, snack, dessert, drink or other.", type="string", enum={"breakfast", "lunch", "dinner", "snack", "dessert", "drink", "other"}, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Recipe created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryRecipe")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function store(StoreLibraryRecipeRequest $request): JsonResponse
    {
        $recipe = $this->libraryRecipeService->create($request->user(), $request->validated());

        return ApiResponse::success(new LibraryRecipeResource($recipe), 'Recipe created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/libraries/recipes/{recipe}",
     *     operationId="libraryRecipeUpdate",
     *     summary="Update a recipe",
     *     description="Changes only the fields sent.",
     *     tags={"Libraries - Recipes"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="recipe",
     *         in="path",
     *         required=true,
     *         description="A recipe id from libraryRecipeIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="title", description="Recipe name.", type="string", maxLength=255),
     *             @OA\Property(property="rating", description="Rating from 1 to 5.", type="integer", minimum=1, maximum=5, nullable=true),
     *             @OA\Property(property="calories", description="Calories.", type="integer", minimum=0, nullable=true),
     *             @OA\Property(property="time_to_make", description="Preparation time in minutes.", type="integer", nullable=true),
     *             @OA\Property(property="servings", description="Number of servings.", type="integer", minimum=1, nullable=true),
     *             @OA\Property(property="cover_path", description="URL of a photo; it is downloaded and stored by solyto.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="link", description="URL of the original recipe.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="description", description="Short description.", type="string", nullable=true),
     *             @OA\Property(property="ingredients", description="Ingredients, each with name, amount (a number) and unit.", type="array", nullable=true, @OA\Items(@OA\Property(property="name", type="string"), @OA\Property(property="amount", type="number", nullable=true), @OA\Property(property="unit", type="string", nullable=true))),
     *             @OA\Property(property="steps", description="Preparation steps as strings, in order.", type="array", nullable=true, @OA\Items(type="string")),
     *             @OA\Property(property="type", description="breakfast, lunch, dinner, snack, dessert, drink or other.", type="string", enum={"breakfast", "lunch", "dinner", "snack", "dessert", "drink", "other"}, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Recipe updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryRecipe")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(UpdateLibraryRecipeRequest $request, LibraryRecipe $recipe): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $recipe), 403);

        $recipe = $this->libraryRecipeService->update($recipe, $request->validated());

        return ApiResponse::success(new LibraryRecipeResource($recipe), 'Recipe updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/libraries/recipes/{recipe}",
     *     operationId="libraryRecipeDestroy",
     *     summary="Delete a recipe",
     *     description="Removes a recipe from the user's library permanently.",
     *     tags={"Libraries - Recipes"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="recipe",
     *         in="path",
     *         required=true,
     *         description="A recipe id from libraryRecipeIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Recipe deleted successfully",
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
    public function destroy(Request $request, LibraryRecipe $recipe): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $recipe), 403);

        $this->libraryRecipeService->destroy($recipe);

        return ApiResponse::success(null, 'Recipe deleted successfully.');
    }

    /**
     * @OA\Post(
     *     path="/libraries/recipes/import/{service}",
     *     operationId="libraryRecipeImport",
     *     summary="Fetch recipe details from a URL",
     *     description="Reads a recipe page on an external service and returns its details to pre-fill libraryRecipeStore. It adds nothing to the library.",
     *     tags={"Libraries - Recipes"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="service",
     *         in="path",
     *         required=true,
     *         description="The service the URL belongs to: chefkoch.",
     *
     *         @OA\Schema(type="string", enum={"chefkoch"})
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"url"},
     *
     *             @OA\Property(property="url", description="URL of the recipe page.", type="string", format="uri", example="https://www.chefkoch.de/rezepte/1632851270878963/Example.html")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Recipe imported successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/RecipeReleaseImport")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Recipe not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function import(Request $request, RecipeServiceEnum $service): JsonResponse
    {
        $data = $request->validate(['url' => 'required|string|url']);

        $recipe = $this->libraryRecipeService->import($service, $data['url']);

        if (! $recipe) {
            return ApiResponse::error('Recipe not found.', 404);
        }

        return ApiResponse::success(new RecipeReleaseResource($recipe), 'Recipe imported successfully.');
    }
}
