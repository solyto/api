<?php

namespace App\Api\Export\Controllers;

use App\Api\ApiResponse;
use App\Api\Export\Jobs\ProcessExport;
use App\Api\Export\Services\ExportService;
use App\Shared\Models\ExportJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ExportController
{
    /**
     * @OA\Post(
     *     path="/export",
     *     operationId="exportStore",
     *     summary="Start a data export (once every 24 hours)",
     *     tags={"Export"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=false,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="features", type="array", description="Defaults to all features", @OA\Items(type="string", enum={"todos","notes","calendars","contacts","feeds","links","music","books","games","recipes","quotes","checkIn","timeTracking","financesIncome","financesWealth"}))
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Export started",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="status", type="string"),
     *                 @OA\Property(property="features", type="array", @OA\Items(type="string"))
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Empty or unknown features", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=429, description="An export was started in the last 24 hours; errors contains export_rate_limited", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function store(Request $request): JsonResponse
    {
        $features = $request->input('features', ExportService::FEATURES);

        if (!is_array($features) || empty($features)) {
            return ApiResponse::error('Features must be a non-empty array.', 422);
        }

        $validFeatures = ExportService::FEATURES;
        $invalid = array_diff($features, $validFeatures);
        if (!empty($invalid)) {
            return ApiResponse::error('Invalid features: '.implode(', ', $invalid), 422);
        }

        $recentExport = ExportJob::where('user_id', $request->user()->id)
            ->where('created_at', '>=', now()->subDay())
            ->latest()
            ->first();

        if ($recentExport) {
            $nextAllowedAt = $recentExport->created_at->copy()->addDay();
            $retryAfter = max(1, (int) ceil(now()->diffInSeconds($nextAllowedAt)));

            // export_rate_limited stays first: clients pick the message from errors[0].
            return ApiResponse::error(
                'You can only export once every 24 hours. Please try again later.',
                429,
                ['export_rate_limited', 'too_many_requests'],
                ['retry_after' => $retryAfter]
            )->header('Retry-After', (string) $retryAfter);
        }

        $job = ExportJob::create([
            'user_id' => $request->user()->id,
            'status' => 'pending',
            'features' => $features,
        ]);

        ProcessExport::dispatch($request->user()->id, $job->id);

        return ApiResponse::success([
            'id' => $job->id,
            'status' => $job->status,
            'features' => $job->features,
        ], 'Export started.', 201);
    }

    /**
     * @OA\Get(
     *     path="/export/status",
     *     operationId="exportStatus",
     *     summary="Get the status of the latest export",
     *     tags={"Export"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Latest export, or null when there is none",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="object", nullable=true,
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="status", type="string", enum={"pending","in_progress","completed","failed"}),
     *                 @OA\Property(property="features", type="array", @OA\Items(type="string")),
     *                 @OA\Property(property="created_at", type="string", format="date-time"),
     *                 @OA\Property(property="expires_at", type="string", format="date-time", description="Completed exports only"),
     *                 @OA\Property(property="is_expired", type="boolean", description="Completed exports only")
     *             )
     *         )
     *     )
     * )
     */
    public function status(Request $request): JsonResponse
    {
        $latest = ExportJob::forUser($request->user()->id)
            ->latest()
            ->first();

        if (!$latest) {
            return ApiResponse::success(null, 'No exports found.');
        }

        $data = [
            'id' => $latest->id,
            'status' => $latest->status,
            'features' => $latest->features,
            'created_at' => $latest->created_at->toIso8601String(),
        ];

        if ($latest->status === 'completed') {
            if (!$latest->fileExists()) {
                $latest->update(['status' => 'failed']);
                $data['status'] = 'failed';
            } else {
                $data['expires_at'] = $latest->expires_at;
                $data['is_expired'] = $latest->isExpired();
            }
        }

        return ApiResponse::success($data, 'Export status.');
    }

    /**
     * @OA\Get(
     *     path="/export/{id}/download",
     *     operationId="exportDownload",
     *     summary="Download a completed export as a zip file",
     *     tags={"Export"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Export ID",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="The export archive",
     *
     *         @OA\MediaType(mediaType="application/zip", @OA\Schema(type="string", format="binary"))
     *     ),
     *
     *     @OA\Response(response=400, description="Export is not ready yet", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Export or its file not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=410, description="Export has expired", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function download(Request $request, int $id)
    {
        $job = ExportJob::forUser($request->user()->id)->find($id);

        if (!$job) {
            return ApiResponse::notFound('Export not found.');
        }

        if ($job->status !== 'completed') {
            return ApiResponse::error('Export is not ready yet.', 400);
        }

        if ($job->isExpired()) {
            return ApiResponse::error('Export has expired.', 410);
        }

        if (!$job->fileExists()) {
            return ApiResponse::notFound('Export file not found.');
        }

        $absolutePath = Storage::disk('user_data')->path($job->file_path);

        return response()->download(
            $absolutePath,
            'export_'.$job->id.'.zip',
            ['Content-Type' => 'application/zip']
        );
    }
}
