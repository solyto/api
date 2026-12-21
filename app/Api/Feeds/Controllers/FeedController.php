<?php

namespace App\Api\Feeds\Controllers;

use App\Api\ApiResponse;
use App\Api\Feeds\Exceptions\FeedException;
use App\Api\Feeds\Models\FeedSubscription;
use App\Api\Feeds\Requests\ListFeedItemsRequest;
use App\Api\Feeds\Requests\StoreFeedSubscriptionRequest;
use App\Api\Feeds\Requests\UpdateFeedSubscriptionRequest;
use App\Api\Feeds\Resources\FeedItemResource;
use App\Api\Feeds\Resources\FeedResource;
use App\Api\Feeds\Resources\FeedSubscriptionResource;
use App\Api\Feeds\Services\FeedService;
use App\Api\HandlesApiAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeedController
{
    use HandlesApiAuth;

    public function __construct(private readonly FeedService $feedService) {}

    /**
     * @OA\Get(
     *     path="/feeds/subscriptions",
     *     operationId="feedSubscriptionIndex",
     *     summary="List feed subscriptions",
     *     description="Returns the feeds the user subscribes to, with their keyword filters. Read their items with feedItemIndex.",
     *     tags={"Feeds"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Feeds retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/FeedSubscription"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function listSubscriptions(Request $request): JsonResponse
    {
        $feeds = $this->feedService->getUserFeeds($request->user()->id);

        return ApiResponse::success(
            FeedSubscriptionResource::collection($feeds),
            'Feeds retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/feeds/items",
     *     operationId="feedItemIndex",
     *     summary="List feed items",
     *     description="Returns items of all subscribed feeds, newest first, after each subscription's whitelist/blacklist filter. Page with offset and limit; meta.has_more says whether another page exists, meta.feed_counts maps each feed_id to its number of items.",
     *     tags={"Feeds"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(name="offset", description="Number of items to skip, for paging.", in="query", required=false, @OA\Schema(type="integer", default=0)),
     *     @OA\Parameter(name="limit", in="query", required=false, description="Page size, or all for every item.", @OA\Schema(type="string", default="50")),
     *     @OA\Parameter(name="feed_id", in="query", required=false, description="Only items of this feed: a feed_id from feedSubscriptionIndex; meta.feed_counts still covers all feeds.", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Feed items retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/FeedItem")),
     *             @OA\Property(
     *                 property="meta",
     *                 type="object",
     *                 @OA\Property(property="has_more", type="boolean", description="Whether a further page may exist (the page was full)"),
     *                 @OA\Property(property="feed_counts", type="object", description="Number of items per feed_id", @OA\AdditionalProperties(type="integer"))
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function listItems(ListFeedItemsRequest $request): JsonResponse
    {
        $offset = (int) $request->query('offset', 0);
        $limitParam = $request->query('limit', '50');
        $limit = $limitParam === 'all' ? null : (int) $limitParam;

        ['items' => $items, 'counts' => $counts] = $this->feedService->getAggregatedItems($request->user()->id, $offset, $limit, $request->validated('feed_id'));

        return ApiResponse::success(
            FeedItemResource::collection($items),
            'Feed items retrieved successfully.',
            meta: ['has_more' => $items->count() === $limit, 'feed_counts' => $counts]
        );
    }

    /**
     * @OA\Get(
     *     path="/feeds/subscriptions/{feedSubscription}",
     *     operationId="feedSubscriptionShow",
     *     summary="Get a feed subscription",
     *     description="Returns one subscription with its feed URL and keyword filters; it does not return items.",
     *     tags={"Feeds"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="feedSubscription",
     *         in="path",
     *         required=true,
     *         description="A subscription id (id) from feedSubscriptionIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Feed retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/FeedSubscription")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Feed not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function showSubscription(Request $request, FeedSubscription $feedSubscription): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $feedSubscription), 403);

        return ApiResponse::success(
            new FeedSubscriptionResource($this->feedService->findSubscription($feedSubscription)),
            'Feed retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/feeds/available",
     *     operationId="feedAvailableIndex",
     *     summary="Browse feeds known to solyto",
     *     description="Returns 50 feeds that any solyto user subscribes to, sorted by title, with their subscriber count. Use feedSearch to find a feed by name.",
     *     tags={"Feeds"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="offset",
     *         in="query",
     *         required=false,
     *         description="Number of feeds to skip, for paging in steps of 50.",
     *
     *         @OA\Schema(type="integer", default=0)
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Feeds retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Feed"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function availableFeeds(Request $request): JsonResponse
    {
        $offset = (int) $request->query('offset', 0);

        return ApiResponse::success(
            FeedResource::collection($this->feedService->getAvailableFeeds($offset)),
            'Feeds retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/feeds/search",
     *     operationId="feedSearch",
     *     summary="Search feeds known to solyto",
     *     description="Returns up to 20 feeds whose title or URL contains the search term, among feeds any solyto user subscribes to. It does not search the web; to add any other feed, pass its URL to feedSubscriptionStore.",
     *     tags={"Feeds"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="search",
     *         in="query",
     *         required=true,
     *         description="Text to find in feed titles and URLs.",
     *
     *         @OA\Schema(type="string", minLength=2, maxLength=100, example="tech")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Feeds retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Feed"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function searchFeeds(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => 'required|string|min:2|max:100',
        ]);

        return ApiResponse::success(
            FeedResource::collection($this->feedService->searchFeeds($data['search'])),
            'Feeds retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/feeds/friends",
     *     operationId="feedFriendIndex",
     *     summary="List feeds friends follow",
     *     description="Returns the feeds the user's friends subscribe to and the user does not, with the names of those friends.",
     *     tags={"Feeds"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Friend feeds retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(
     *                     @OA\Property(property="id", type="string", format="uuid", description="The feed id"),
     *                     @OA\Property(property="title", type="string"),
     *                     @OA\Property(property="url", type="string", format="uri", description="The feed URL, for feedSubscriptionStore"),
     *                     @OA\Property(property="subscriber_count", type="integer"),
     *                     @OA\Property(property="friend_names", type="array", @OA\Items(type="string"))
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function friendFeeds(Request $request): JsonResponse
    {
        $feeds = $this->feedService->getFriendFeeds($request->user()->id);

        return ApiResponse::success($feeds, 'Friend feeds retrieved successfully.');
    }

    /**
     * @OA\Post(
     *     path="/feeds/test",
     *     operationId="feedTest",
     *     summary="Preview a feed without subscribing",
     *     description="Fetches a feed (or the feed a website links to) and returns its first 5 items, so a URL can be checked before feedSubscriptionStore. Nothing is saved.",
     *     tags={"Feeds"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"url"},
     *
     *             @OA\Property(property="url", type="string", format="uri", example="https://example.com/feed.xml", description="Feed URL, or a website URL whose linked feed is used.")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Feed items retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(
     *                     @OA\Property(property="id", type="string"),
     *                     @OA\Property(property="title", type="string"),
     *                     @OA\Property(property="link", type="string", format="uri"),
     *                     @OA\Property(property="published_at", type="string", format="date-time")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(
     *         response=422,
     *         description="Validation error or the feed URL does not resolve (ValidationErrorResponse), or the URL is not a feed or not allowed (ErrorResponse)",
     *
     *         @OA\JsonContent(oneOf={@OA\Schema(ref="#/components/schemas/ValidationErrorResponse"), @OA\Schema(ref="#/components/schemas/ErrorResponse")})
     *     )
     * )
     */
    public function testFeed(Request $request): JsonResponse
    {
        $data = $request->validate([
            'url' => 'required|string|url',
        ]);

        $items = $this->feedService->getTestFeedItems($data['url']);

        if (! $items) {
            return ApiResponse::error('Feed URL doesn\'t seem valid.', 422);
        }

        return ApiResponse::success(
            array_slice($items, 0, 5),
            'Feed items retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/feeds/subscriptions",
     *     operationId="feedSubscriptionStore",
     *     summary="Subscribe to a feed",
     *     description="Subscribes the user to an RSS/Atom feed by URL (a website URL works if it links a feed). 409 if already subscribed; there is a per-user subscription limit.",
     *     tags={"Feeds"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"title","url"},
     *
     *             @OA\Property(property="title", description="Name to show for the feed.", type="string"),
     *             @OA\Property(property="url", type="string", format="uri", description="Feed URL, or a website URL whose linked feed is subscribed and stored."),
     *             @OA\Property(property="whitelist", description="Comma-separated keywords, case-insensitive, matched against item titles and descriptions; when set, only items containing one of them are shown.", type="string", nullable=true),
     *             @OA\Property(property="blacklist", description="Comma-separated keywords, case-insensitive, matched against item titles and descriptions; items containing one of them are hidden.", type="string", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Feed created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/FeedSubscription")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=409, description="Already subscribed to this feed", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(
     *         response=422,
     *         description="Validation error, the feed URL does not resolve or is not allowed, or the subscription limit is reached (ValidationErrorResponse), or the URL is not a feed (ErrorResponse)",
     *
     *         @OA\JsonContent(oneOf={@OA\Schema(ref="#/components/schemas/ValidationErrorResponse"), @OA\Schema(ref="#/components/schemas/ErrorResponse")})
     *     )
     * )
     */
    public function storeSubscription(StoreFeedSubscriptionRequest $request): JsonResponse
    {
        $data = $request->validated();
        try {
            $subscription = $this->feedService->createSubscription(
                $request->user(),
                $data['title'],
                $data['url'],
                $data['whitelist'] ?? null,
                $data['blacklist'] ?? null
            );
        } catch (\App\Api\Feeds\Exceptions\FeedAlreadySubscribedException $e) {
            report($e);
            return ApiResponse::error('Already subscribed to this feed.', 409);
        } catch (FeedException $e) {
            report($e);
            return ApiResponse::error('Feed URL doesn\'t seem valid.', 422);
        }

        return ApiResponse::success(
            new FeedSubscriptionResource($subscription),
            'Feed created successfully.',
            201
        );
    }

    /**
     * @OA\Put(
     *     path="/feeds/subscriptions/{feedSubscription}",
     *     operationId="feedSubscriptionUpdate",
     *     summary="Rename a subscription or change its filters",
     *     description="Changes the title or keyword filters of a subscription; only the fields sent change. The feed URL cannot be changed (subscribe again instead).",
     *     tags={"Feeds"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="feedSubscription",
     *         in="path",
     *         required=true,
     *         description="A subscription id (id) from feedSubscriptionIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="title", description="Name to show for the feed; cannot be empty.", type="string"),
     *             @OA\Property(property="whitelist", description="Comma-separated keywords, case-insensitive, matched against item titles and descriptions; null removes the filter.", type="string", nullable=true),
     *             @OA\Property(property="blacklist", description="Comma-separated keywords, case-insensitive, matched against item titles and descriptions; null removes the filter.", type="string", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Feed updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/FeedSubscription")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function updateSubscription(UpdateFeedSubscriptionRequest $request, FeedSubscription $feedSubscription): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $feedSubscription), 403);

        $feedSubscription = $this->feedService->updateSubscription($feedSubscription, $request->validated());

        return ApiResponse::success(
            new FeedSubscriptionResource($feedSubscription),
            'Feed updated successfully.'
        );
    }

    /**
     * @OA\Delete(
     *     path="/feeds/subscriptions/{feedSubscription}",
     *     operationId="feedSubscriptionDestroy",
     *     summary="Unsubscribe from a feed",
     *     description="Removes the subscription; its items no longer appear in feedItemIndex.",
     *     tags={"Feeds"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="feedSubscription",
     *         in="path",
     *         required=true,
     *         description="A subscription id (id) from feedSubscriptionIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Feed deleted successfully",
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
    public function destroySubscription(Request $request, FeedSubscription $feedSubscription): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $feedSubscription), 403);

        $this->feedService->deleteSubscription($feedSubscription);

        return ApiResponse::success(null, 'Feed deleted successfully.');
    }
}
