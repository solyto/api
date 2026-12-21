<?php

namespace App\Api\Notifications\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\Notifications\Requests\UpdateNotificationSettingsRequest;
use App\Api\Notifications\Resources\NotificationSettingsResource;
use App\Api\Users\Models\UserNotificationSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationSettingsController
{
    use HandlesApiAuth;

    /**
     * @OA\Get(
     *     path="/notifications/settings",
     *     operationId="notificationSettingsShow",
     *     description="Returns, per kind of notification, whether it is sent in the app (ui), by email, as push and via Telegram.",
     *     summary="Get notification settings",
     *     tags={"Notifications"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Notification settings retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/NotificationSettings")
     *         )
     *     )
     * )
     */
    public function show(Request $request): JsonResponse
    {
        $settings = UserNotificationSettings::firstOrCreate(
            ['user_id' => $request->user()->id],
            []
        );

        return ApiResponse::success(
            new NotificationSettingsResource($settings),
            'Notification settings retrieved successfully.'
        );
    }

    /**
     * @OA\Put(
     *     path="/notifications/settings",
     *     operationId="notificationSettingsUpdate",
     *     description="Switches notification channels on or off; only the fields sent change.",
     *     summary="Update notification settings",
     *     tags={"Notifications"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=false,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="music_release_ui", type="boolean", description="Notify about new releases by favourite artists in the app."),
     *             @OA\Property(property="music_release_email", type="boolean", description="Notify about new releases by favourite artists by email."),
     *             @OA\Property(property="music_release_push", type="boolean", description="Notify about new releases by favourite artists as browser/phone push."),
     *             @OA\Property(property="music_release_telegram", type="boolean", description="Notify about new releases by favourite artists via the Telegram bot."),
     *             @OA\Property(property="book_release_ui", type="boolean", description="Notify about new releases by favourite authors in the app."),
     *             @OA\Property(property="book_release_email", type="boolean", description="Notify about new releases by favourite authors by email."),
     *             @OA\Property(property="book_release_push", type="boolean", description="Notify about new releases by favourite authors as browser/phone push."),
     *             @OA\Property(property="book_release_telegram", type="boolean", description="Notify about new releases by favourite authors via the Telegram bot."),
     *             @OA\Property(property="friend_request_ui", type="boolean", description="Notify about friend requests in the app."),
     *             @OA\Property(property="friend_request_email", type="boolean", description="Notify about friend requests by email."),
     *             @OA\Property(property="friend_request_push", type="boolean", description="Notify about friend requests as browser/phone push."),
     *             @OA\Property(property="friend_request_telegram", type="boolean", description="Notify about friend requests via the Telegram bot."),
     *             @OA\Property(property="daily_day_reminder_ui", type="boolean", description="Notify about the daily overview of the day in the app."),
     *             @OA\Property(property="daily_day_reminder_email", type="boolean", description="Notify about the daily overview of the day by email."),
     *             @OA\Property(property="daily_day_reminder_push", type="boolean", description="Notify about the daily overview of the day as browser/phone push."),
     *             @OA\Property(property="daily_day_reminder_telegram", type="boolean", description="Notify about the daily overview of the day via the Telegram bot."),
     *             @OA\Property(property="daily_check_in_reminder_ui", type="boolean", description="Notify about the daily check-in reminder in the app."),
     *             @OA\Property(property="daily_check_in_reminder_email", type="boolean", description="Notify about the daily check-in reminder by email."),
     *             @OA\Property(property="daily_check_in_reminder_push", type="boolean", description="Notify about the daily check-in reminder as browser/phone push."),
     *             @OA\Property(property="daily_check_in_reminder_telegram", type="boolean", description="Notify about the daily check-in reminder via the Telegram bot."),
     *             @OA\Property(property="calendar_share_ui", type="boolean", description="Notify about calendars shared with the user in the app."),
     *             @OA\Property(property="calendar_share_email", type="boolean", description="Notify about calendars shared with the user by email."),
     *             @OA\Property(property="calendar_share_push", type="boolean", description="Notify about calendars shared with the user as browser/phone push."),
     *             @OA\Property(property="calendar_share_telegram", type="boolean", description="Notify about calendars shared with the user via the Telegram bot."),
     *             @OA\Property(property="dev_request_comment_ui", type="boolean", description="Notify about comments on the user's dev requests in the app."),
     *             @OA\Property(property="dev_request_comment_email", type="boolean", description="Notify about comments on the user's dev requests by email."),
     *             @OA\Property(property="dev_request_comment_push", type="boolean", description="Notify about comments on the user's dev requests as browser/phone push."),
     *             @OA\Property(property="dev_request_comment_telegram", type="boolean", description="Notify about comments on the user's dev requests via the Telegram bot."),
     *             @OA\Property(property="export_ready_ui", type="boolean", description="Notify about a finished data export in the app."),
     *             @OA\Property(property="export_ready_email", type="boolean", description="Notify about a finished data export by email."),
     *             @OA\Property(property="export_ready_push", type="boolean", description="Notify about a finished data export as browser/phone push."),
     *             @OA\Property(property="export_ready_telegram", type="boolean", description="Notify about a finished data export via the Telegram bot."),
     *             @OA\Property(property="movie_release_ui", type="boolean", description="Notify about new movie releases in favourite genres in the app."),
     *             @OA\Property(property="movie_release_email", type="boolean", description="Notify about new movie releases in favourite genres by email."),
     *             @OA\Property(property="movie_release_push", type="boolean", description="Notify about new movie releases in favourite genres as browser/phone push."),
     *             @OA\Property(property="movie_release_telegram", type="boolean", description="Notify about new movie releases in favourite genres via the Telegram bot."),
     *             @OA\Property(property="alert_ui", type="boolean", description="Notify about alerts and reached goals in the app."),
     *             @OA\Property(property="alert_email", type="boolean", description="Notify about alerts and reached goals by email."),
     *             @OA\Property(property="alert_push", type="boolean", description="Notify about alerts and reached goals as browser/phone push."),
     *             @OA\Property(property="alert_telegram", type="boolean", description="Notify about alerts and reached goals via the Telegram bot.")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Notification settings updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/NotificationSettings")
     *         )
     *     )
     * )
     */
    public function update(UpdateNotificationSettingsRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $settings = UserNotificationSettings::updateOrCreate(
            ['user_id' => $request->user()->id],
            $validated
        );

        return ApiResponse::success(
            new NotificationSettingsResource($settings),
            'Notification settings updated successfully.'
        );
    }
}
