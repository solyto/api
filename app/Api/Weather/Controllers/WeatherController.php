<?php

namespace App\Api\Weather\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\Weather\Resources\DailyWeatherForecastResource;
use App\Api\Weather\Services\WeatherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WeatherController
{
    use HandlesApiAuth;

    public function __construct(private readonly WeatherService $weatherService) {}

    /**
     * @OA\Get(
     *     path="/weather/today",
     *     operationId="weatherToday",
     *     summary="Get today's weather",
     *     description="Returns today's forecast for the city in the user's settings, in their temperature unit. Without a configured city, data is {city: null, configured: false}.",
     *     tags={"Weather"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Weather forecast retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/DailyWeatherForecast")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=500,
     *         description="Server error"
     *     )
     * )
     */
    public function today(Request $request): JsonResponse
    {
        $settings = $request->user()->settings;
        $hasLocation = $settings && $settings->weather_latitude && $settings->weather_longitude;

        if (!$hasLocation) {
            return ApiResponse::success([
                'city' => null,
                'configured' => false,
            ], 'Weather location not configured.');
        }

        $forecast = $this->weatherService->getDailyForecast(
            latitude: (float) $settings->weather_latitude,
            longitude: (float) $settings->weather_longitude,
            timezone: $settings->timezone ?? 'Europe/Berlin'
        );

        if (empty($forecast)) {
            return ApiResponse::serverError();
        }

        return ApiResponse::success(
            new DailyWeatherForecastResource($forecast, $settings->weather_city, $settings->temperature_unit ?? 'c'),
            'Weather forecast retrieved successfully.'
        );
    }
}
