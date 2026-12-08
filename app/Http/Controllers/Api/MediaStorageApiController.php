<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Shared S3 Media & Document Storage (Exposed REST API)
 * Description: Uploads validated images and PDFs (max 10MB) to AWS S3 and streams stored media inline.
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Media\UploadMediaRequest;
use App\Services\Storage\S3MediaStorageService;
use App\Support\StandardApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaStorageApiController extends Controller
{
    public function __construct(
        private readonly S3MediaStorageService $mediaStorage
    ) {
    }

    public function upload(UploadMediaRequest $request): JsonResponse
    {
        $file = $request->file('file');
        $requestedFolder = $request->validated('folder');
        $detectedMime = strtolower((string) ($file?->getMimeType() ?? ''));

        $folder = is_string($requestedFolder) && $requestedFolder !== ''
            ? $requestedFolder
            : ($detectedMime === 'application/pdf' ? 'pdfs' : 'images');

        $mode = match ($folder) {
            'profile-pictures', 'images' => S3MediaStorageService::MODE_IMAGE,
            'pdfs' => S3MediaStorageService::MODE_PDF,
            default => S3MediaStorageService::MODE_IMAGE_OR_PDF,
        };

        $stored = $this->mediaStorage->storeUploadedFile(
            file: $file,
            directory: $folder,
            mode: $mode,
            fieldName: 'file',
        );

        return response()->json([
            'status' => 'ok',
            'data' => $stored,
        ], 201)->header('X-Request-Id', StandardApiResponse::resolveRequestId($request));
    }

    public function show(Request $request): StreamedResponse|JsonResponse|RedirectResponse
    {
        $requestId = StandardApiResponse::resolveRequestId($request);
        $path = trim((string) $request->query('path', ''));

        // Strictly allow only public media folders; never bypass Module 3 BOLA on leave-attachments/.
        if (! $this->mediaStorage->isSafePath($path, S3MediaStorageService::PUBLIC_MEDIA_DIRECTORIES)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid or unauthorized media path.',
            ], 403)->header('X-Request-Id', $requestId);
        }

        $disk = $this->mediaStorage->diskName();
        if (! $this->mediaStorage->exists($disk, $path)) {
            return response()->json([
                'status' => 'error',
                'message' => 'The requested media file does not exist.',
            ], 404)->header('X-Request-Id', $requestId);
        }

        $format = strtolower(trim((string) $request->query('format', '')));
        $wantsUrl = $format === 'url' || $request->boolean('signed');
        $wantsRedirect = $request->boolean('redirect');

        if ($wantsUrl || $wantsRedirect) {
            $options = $this->mediaStorage->inlineResponseOptions(null, $path);
            $signed = $this->mediaStorage->temporarySignedUrlDetails(
                $disk,
                $path,
                $options,
                null,
                S3MediaStorageService::PUBLIC_MEDIA_DIRECTORIES
            );

            if ($wantsUrl) {
                $streamUrl = url('/api/media/file').'?path='.rawurlencode($path);

                return response()->json([
                    'status' => 'ok',
                    'data' => [
                        'disk' => $disk,
                        'path' => $path,
                        'url' => $signed['signed'] && is_string($signed['url']) ? $signed['url'] : $streamUrl,
                        'stream_url' => $streamUrl,
                        'signed' => $signed['signed'],
                        'expires_at' => $signed['expires_at'],
                        'ttl_seconds' => $signed['ttl_seconds'],
                    ],
                ])
                    ->header('X-Request-Id', $requestId)
                    ->header('Cache-Control', 'no-store');
            }

            if ($signed['signed'] && is_string($signed['url'])) {
                return redirect()->away($signed['url'], 302)
                    ->header('X-Request-Id', $requestId)
                    ->header('Cache-Control', 'no-store');
            }
        }

        $response = $this->mediaStorage->streamFile($disk, $path);
        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }
}
