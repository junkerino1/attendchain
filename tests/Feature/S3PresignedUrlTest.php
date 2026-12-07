<?php

/**
 * Author: Leong Kai Sheng
 * Module: Global AWS S3 2-Hour Pre-Signed URL & Profile Resolver Verification
 * Description: Verifies 2-hour (7200s) SigV4 pre-signed URL generation, TTL clamping, URL normalization,
 *              fail-soft credential handling, BOLA enforcement, inline streaming preservation, and
 *              canonical-URL DB persistence across S3MediaStorageService, Media API, Leave API, and User API.
 */

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\Cohort;
use App\Models\CourseOffering;
use App\Models\LeaveRequest;
use App\Models\Student;
use App\Models\User;
use App\Services\Storage\S3MediaStorageService;
use App\Services\Users\ProfilePictureUrlResolver;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\AttendChainModule3Seeder;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use Tests\TestCase;

class S3PresignedUrlTest extends TestCase
{
    use RefreshDatabase;

    private string $tempLedgerPath;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::preventStrayRequests();

        $this->tempLedgerPath = sys_get_temp_dir().'/attendchain_s3_presign_ledger_'.uniqid('', true).'.json';

        config([
            'app.key' => config('app.key') ?: 'base64:'.base64_encode(random_bytes(32)),
            'services.api_jwt_secret' => str_repeat('b', 64),
            'attendchain.integration.mode' => 'auto',
            'attendchain.integration.modules.attendance.enabled' => false,
            'attendchain.mail.mailer' => 'array',
            'audit_user.blockchain.driver' => 'embedded',
            'audit_user.blockchain.embedded_ledger_path' => $this->tempLedgerPath,
            'audit_user.ai.driver' => 'rule_based',
            'audit_user.auto_audit.enabled' => true,
            'audit_user.integration.notification_http_enabled' => false,
            'audit_user.integration.catalog_http_enabled' => false,
            'audit_user.media.profile_picture_signed_ttl_minutes' => 120,
            'audit_user.rate_limits.user_read' => 120,
            'audit_user.rate_limits.user_write' => 120,
            'attendchain.rate_limits.portal_read' => 120,
            'attendchain.rate_limits.notification_write' => 120,
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        Storage::forgetDisk('s3');
        Auth::forgetGuards();

        if (isset($this->tempLedgerPath) && is_file($this->tempLedgerPath)) {
            @unlink($this->tempLedgerPath);
        }

        parent::tearDown();
    }

    public function test_s3_media_storage_service_caps_ttl_at_two_hours_and_generates_sigv4_urls(): void
    {
        config([
            'filesystems.disks.s3.driver' => 's3',
            'filesystems.disks.s3.key' => 'AKIAIOSFODNN7EXAMPLE',
            'filesystems.disks.s3.secret' => 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY',
            'filesystems.disks.s3.region' => 'ap-southeast-1',
            'filesystems.disks.s3.bucket' => 'attendchain-static',
            'filesystems.disks.s3.url' => null,
            'filesystems.disks.s3.endpoint' => null,
            'filesystems.disks.s3.use_path_style_endpoint' => false,
            'filesystems.disks.s3.http_handler' => null,
        ]);
        Storage::forgetDisk('s3');

        $this->assertInstanceOf(AwsS3V3Adapter::class, Storage::disk('s3')->getAdapter());
        $this->assertSame(120, S3MediaStorageService::DEFAULT_SIGNED_URL_TTL_MINUTES);
        $this->assertSame(120, S3MediaStorageService::MAX_SIGNED_URL_TTL_MINUTES);

        $storage = app(S3MediaStorageService::class);
        $resolver = app(ProfilePictureUrlResolver::class);

        // 1. Default TTL and clamping (1..120 minutes)
        $this->assertSame(120, $storage->signedUrlTtlMinutes());
        $this->assertSame(120, $storage->signedUrlTtlMinutes(999));
        $this->assertSame(1, $storage->signedUrlTtlMinutes(0));
        $this->assertSame(1, $storage->signedUrlTtlMinutes(-5));
        $this->assertSame(45, $storage->signedUrlTtlMinutes(45));

        foreach (array_keys((array) config('attendchain.storage', [])) as $storageKey) {
            if (str_contains($storageKey, 'ttl')) {
                config(["attendchain.storage.{$storageKey}" => 999]);
                $this->assertSame(120, $storage->signedUrlTtlMinutes());
                config(["attendchain.storage.{$storageKey}" => 0]);
                $this->assertSame(1, $storage->signedUrlTtlMinutes());
                config(["attendchain.storage.{$storageKey}" => -5]);
                $this->assertSame(1, $storage->signedUrlTtlMinutes());
                config(["attendchain.storage.{$storageKey}" => 45]);
                $this->assertSame(45, $storage->signedUrlTtlMinutes());
                config(["attendchain.storage.{$storageKey}" => 120]);
            }
        }

        config(['audit_user.media.profile_picture_signed_ttl_minutes' => 999]);
        $this->assertSame(120, $resolver->ttlMinutes());
        config(['audit_user.media.profile_picture_signed_ttl_minutes' => 0]);
        $this->assertSame(1, $resolver->ttlMinutes());
        config(['audit_user.media.profile_picture_signed_ttl_minutes' => -5]);
        $this->assertSame(1, $resolver->ttlMinutes());
        config(['audit_user.media.profile_picture_signed_ttl_minutes' => 45]);
        $this->assertSame(45, $resolver->ttlMinutes());
        config(['audit_user.media.profile_picture_signed_ttl_minutes' => null]);
        $this->assertSame(120, $resolver->ttlMinutes());
        config(['audit_user.media.profile_picture_signed_ttl_minutes' => 120]);

        // 2. Offline SigV4 temporary URL details
        $details = $storage->temporarySignedUrlDetails('s3', 'leave-attachments/mc-check.pdf');
        $this->assertTrue($details['signed']);
        $this->assertSame(7200, $details['ttl_seconds']);
        $this->assertNotEmpty($details['expires_at']);
        $expiresAt = CarbonImmutable::parse((string) $details['expires_at']);
        $ttlDiff = (int) round(CarbonImmutable::now('UTC')->diffInSeconds($expiresAt, false));
        $this->assertGreaterThanOrEqual(7190, $ttlDiff);
        $this->assertLessThanOrEqual(7200, $ttlDiff);

        $signedUrl = (string) $details['url'];
        $this->assertStringContainsString('attendchain-static', $signedUrl);
        $this->assertStringContainsString('leave-attachments/mc-check.pdf', $signedUrl);
        $this->assertSigV4TwoHourQuery($signedUrl);

        $directSigned = $storage->temporarySignedUrl('s3', 'images/avatar-direct.png');
        $this->assertNotNull($directSigned);
        $this->assertSigV4TwoHourQuery($directSigned);

        // 3. Supported S3 URL formats + raw relative keys
        $formatInputs = [
            ['https://attendchain-static.s3.ap-southeast-1.amazonaws.com/images/vhost.png', 'images/vhost.png'],
            ['https://attendchain-static.s3.amazonaws.com/profile-pictures/vhost-global.png?X-Amz-Signature=old', 'profile-pictures/vhost-global.png'],
            ['https://attendchain-static.s3-ap-southeast-1.amazonaws.com/images/vhost-dash.png', 'images/vhost-dash.png'],
            ['https://s3.ap-southeast-1.amazonaws.com/attendchain-static/images/path-style.png', 'images/path-style.png'],
            ['https://s3.amazonaws.com/attendchain-static/images/path-global.png', 'images/path-global.png'],
            ['https://attendchain-static.s3.dualstack.ap-southeast-1.amazonaws.com/images/dualstack-vhost.png', 'images/dualstack-vhost.png'],
            ['https://s3.dualstack.ap-southeast-1.amazonaws.com/attendchain-static/images/dualstack-path.png', 'images/dualstack-path.png'],
            ['https://attendchain-static.s3-accelerate.amazonaws.com/images/accelerate.png', 'images/accelerate.png'],
            ['s3://attendchain-static/images/s3-uri.png', 'images/s3-uri.png'],
            ['images/relative-key.png', 'images/relative-key.png'],
        ];

        foreach ($formatInputs as [$input, $expectedKey]) {
            $this->assertSame($expectedKey, $storage->extractS3ObjectKey($input), "Failed extracting key for {$input}");
            $canonical = $storage->normalizeS3UrlForStorage($input);
            $this->assertSame("https://attendchain-static.s3.ap-southeast-1.amazonaws.com/{$expectedKey}", $canonical);
            $reSigned = $storage->signUrlIfS3($input);
            $this->assertNotNull($reSigned);
            $this->assertSigV4TwoHourQuery($reSigned);
        }

        // Custom AWS_S3_URL
        config(['filesystems.disks.s3.url' => 'https://cdn.attendchain.test/static']);
        $customUrlInput = 'https://cdn.attendchain.test/static/images/custom-cdn.png?X-Amz-Signature=old';
        $this->assertSame('images/custom-cdn.png', $storage->extractS3ObjectKey($customUrlInput));
        $this->assertSame('https://cdn.attendchain.test/static/images/custom-cdn.png', $storage->normalizeS3UrlForStorage($customUrlInput));
        $customSigned = $storage->signUrlIfS3($customUrlInput);
        $this->assertNotNull($customSigned);
        $this->assertSigV4TwoHourQuery($customSigned);
        config(['filesystems.disks.s3.url' => null]);

        // Custom AWS_S3_ENDPOINT (path-style and virtual-hosted)
        config(['filesystems.disks.s3.endpoint' => 'https://minio.attendchain.local:9000']);
        $this->assertSame(
            'images/minio-path.png',
            $storage->extractS3ObjectKey('https://minio.attendchain.local:9000/attendchain-static/images/minio-path.png')
        );
        $this->assertSame(
            'images/minio-vhost.png',
            $storage->extractS3ObjectKey('https://attendchain-static.minio.attendchain.local:9000/images/minio-vhost.png')
        );
        $minioSigned = $storage->signUrlIfS3('https://minio.attendchain.local:9000/attendchain-static/images/minio-path.png');
        $this->assertNotNull($minioSigned);
        $this->assertSigV4TwoHourQuery($minioSigned);
        config(['filesystems.disks.s3.endpoint' => null]);

        // 4. Reject foreign buckets and path traversal
        $rejected = [
            'https://other-bucket.s3.ap-southeast-1.amazonaws.com/images/foreign.png',
            'https://s3.ap-southeast-1.amazonaws.com/other-bucket/images/foreign.png',
            's3://other-bucket/images/foreign.png',
            'https://attendchain-static.s3.ap-southeast-1.amazonaws.com/images/../.env',
            'https://attendchain-static.s3.ap-southeast-1.amazonaws.com/images/%2e%2e/.env',
            '../config/app.php',
            'images/../../secret.pdf',
        ];

        foreach ($rejected as $badInput) {
            $this->assertNull($storage->extractS3ObjectKey($badInput), "Expected null key for {$badInput}");
            $unchanged = $storage->signUrlIfS3($badInput);
            $this->assertSame($badInput, $unchanged);
            $this->assertStringNotContainsString('X-Amz-Signature=', (string) $unchanged);
        }

        // ProfilePictureUrlResolver must NEVER sign leave-attachments/, pdfs/, or documents/
        foreach ([
            'https://attendchain-static.s3.ap-southeast-1.amazonaws.com/leave-attachments/mc.pdf',
            'https://attendchain-static.s3.ap-southeast-1.amazonaws.com/pdfs/report.pdf',
            'https://attendchain-static.s3.ap-southeast-1.amazonaws.com/documents/letter.docx',
            'leave-attachments/mc.pdf',
            'pdfs/report.pdf',
            'documents/letter.docx',
        ] as $disallowedProfileUrl) {
            $this->assertNull($resolver->extractS3ObjectKey($disallowedProfileUrl));
            $this->assertSame($disallowedProfileUrl, $resolver->resolveForResponse($disallowedProfileUrl));
            $this->assertStringNotContainsString('X-Amz-Signature=', (string) $resolver->resolveForResponse($disallowedProfileUrl));
        }

        // ProfilePictureUrlResolver normalizes S3 avatar URLs and preserves external/empty values
        $canonicalAvatar = 'https://attendchain-static.s3.ap-southeast-1.amazonaws.com/profile-pictures/unit-avatar.png';
        $signedAvatar = (string) $resolver->resolveForResponse($canonicalAvatar);
        $this->assertSigV4TwoHourQuery($signedAvatar);
        $this->assertSame($canonicalAvatar, $resolver->normalizeForStorage($signedAvatar));
        $this->assertSame(
            'https://attendchain-static.s3.ap-southeast-1.amazonaws.com/images/unit-img.png',
            $resolver->normalizeForStorage('s3://attendchain-static/images/unit-img.png')
        );
        $googleAvatar = 'https://lh3.googleusercontent.com/a/example-photo=s96-c';
        $this->assertSame($googleAvatar, $resolver->normalizeForStorage($googleAvatar));
        $this->assertSame($googleAvatar, $resolver->resolveForResponse($googleAvatar));
        $this->assertNull($resolver->normalizeForStorage(null));
        $this->assertNull($resolver->normalizeForStorage('   '));
        $this->assertNull($resolver->resolveForResponse(null));
        $this->assertNull($resolver->resolveForResponse('   '));

        // 5. Missing S3 credentials without IAM env fails soft (signed: false, no network hang)
        config([
            'filesystems.disks.s3.key' => null,
            'filesystems.disks.s3.secret' => null,
        ]);
        Storage::forgetDisk('s3');

        $noCredsDetails = $this->withClearedAwsEnv(
            static fn (): array => $storage->temporarySignedUrlDetails('s3', 'images/no-creds.png')
        );

        $this->assertFalse($noCredsDetails['signed']);
        $this->assertNull($noCredsDetails['expires_at']);
        $this->assertStringNotContainsString('X-Amz-Signature=', (string) $noCredsDetails['url']);
    }

    public function test_media_upload_and_file_endpoint_return_two_hour_signed_urls_and_preserve_streaming_and_bola(): void
    {
        $studentToken = $this->configureS3AndSeedTokens()['student-wei'];
        $captured = [];
        $this->fakeS3WithTwoHourSigner($captured);

        $png = UploadedFile::fake()->createWithContent('campus_photo.png', $this->validOneByOnePngBytes());
        $uploadRes = $this->actingWithToken($studentToken)
            ->post('/api/media/upload', ['file' => $png], ['Accept' => 'application/json']);

        $uploadRes->assertStatus(201);
        $imgData = $this->unwrapEnvelopeData($uploadRes->json());

        $this->assertSame('s3', $imgData['disk'] ?? null);
        $imgPath = (string) ($imgData['path'] ?? '');
        $this->assertStringStartsWith('images/', $imgPath);
        $this->assertSame(
            "https://attendchain-static.s3.ap-southeast-1.amazonaws.com/{$imgPath}",
            $imgData['canonical_url'] ?? null
        );
        $this->assertStringNotContainsString('X-Amz-Signature=', (string) ($imgData['canonical_url'] ?? ''));
        $this->assertSigV4TwoHourQuery((string) ($imgData['url'] ?? ''));
        $this->assertSame(7200, $imgData['url_ttl_seconds'] ?? null);
        $this->assertNotEmpty($imgData['url_expires_at'] ?? null);
        $this->assertCapturedTwoHourExpirations($captured, 1);

        // GET /api/media/file?path=...&format=url -> 200 JSON with signed URL + no-store
        $captured = [];
        $urlRes = $this->actingWithToken($studentToken)
            ->get('/api/media/file?path='.urlencode($imgPath).'&format=url', ['Accept' => 'application/json']);

        $urlRes->assertStatus(200);
        $this->assertStringContainsString('no-store', (string) $urlRes->headers->get('Cache-Control'));
        $urlData = $this->unwrapEnvelopeData($urlRes->json());
        $this->assertTrue((bool) ($urlData['signed'] ?? false));
        $this->assertSame(7200, $urlData['ttl_seconds'] ?? null);
        $this->assertNotEmpty($urlData['expires_at'] ?? null);
        $this->assertSigV4TwoHourQuery((string) ($urlData['url'] ?? ''));
        $this->assertCapturedTwoHourExpirations($captured, 1);

        // GET /api/media/file?path=...&redirect=1 -> 302 redirect to signed URL + no-store
        $captured = [];
        $redirectRes = $this->actingWithToken($studentToken)
            ->get('/api/media/file?path='.urlencode($imgPath).'&redirect=1');

        $redirectRes->assertStatus(302);
        $this->assertStringContainsString('no-store', (string) $redirectRes->headers->get('Cache-Control'));
        $location = (string) $redirectRes->headers->get('Location');
        $this->assertStringContainsString($imgPath, $location);
        $this->assertSigV4TwoHourQuery($location);
        $this->assertCapturedTwoHourExpirations($captured, 1);

        // Default GET /api/media/file?path=... -> 200 inline binary stream with nosniff
        $streamRes = $this->actingWithToken($studentToken)
            ->get('/api/media/file?path='.urlencode($imgPath));

        $streamRes->assertStatus(200);
        $this->assertSame('nosniff', $streamRes->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('inline', (string) $streamRes->headers->get('Content-Disposition'));

        // Module 3 BOLA protection: leave-attachments/ must return 403 for both format=url and redirect=1
        Storage::disk('s3')->put('leave-attachments/secret.pdf', "%PDF-1.4\n%%EOF");
        $captured = [];

        $this->actingWithToken($studentToken)
            ->get('/api/media/file?path='.urlencode('leave-attachments/secret.pdf').'&format=url', ['Accept' => 'application/json'])
            ->assertStatus(403);

        $this->actingWithToken($studentToken)
            ->get('/api/media/file?path='.urlencode('leave-attachments/secret.pdf').'&redirect=1')
            ->assertStatus(403);

        $this->assertSame([], $captured);
    }

    public function test_leave_request_resource_and_attachment_endpoint_return_two_hour_signed_s3_urls_with_bola(): void
    {
        $tokens = $this->configureS3AndSeedTokens();
        $captured = [];
        $this->fakeS3WithTwoHourSigner($captured);

        $offering = CourseOffering::query()->where('offering_code', 'BMIT3173-202610')->firstOrFail();
        $pdf = UploadedFile::fake()->createWithContent(
            'clinic_mc.pdf',
            "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF"
        );

        // 1. POST /api/leaves stores canonical path in DB and returns 2-hour signed inline attachment_url
        $storeRes = $this->actingWithToken($tokens['student-wei'])
            ->post('/api/leaves', [
                'course_offering_id' => $offering->id,
                'leave_type' => 'medical',
                'start_date' => '2026-12-18',
                'end_date' => '2026-12-18',
                'reason' => 'Medical appointment requiring 2-hour pre-signed attachment verification.',
                'attachment' => $pdf,
            ], ['Accept' => 'application/json']);

        $storeRes->assertStatus(201);
        $storeData = $this->unwrapEnvelopeData($storeRes->json());
        $leaveId = (int) ($storeData['id'] ?? 0);
        $this->assertGreaterThan(0, $leaveId);

        $this->assertTrue((bool) ($storeData['has_attachment_file'] ?? false));
        $this->assertSame(7200, $storeData['attachment_url_ttl_seconds'] ?? null);
        $this->assertNotEmpty($storeData['attachment_url_expires_at'] ?? null);
        $this->assertSigV4TwoHourQuery((string) ($storeData['attachment_url'] ?? ''));
        $this->assertStringContainsString('response-content-disposition=', (string) ($storeData['attachment_url'] ?? ''));
        $this->assertStringContainsString('inline', (string) ($storeData['attachment_url'] ?? ''));

        $this->assertCapturedTwoHourExpirations($captured, 1);
        $this->assertStringContainsString('inline', (string) ($captured[0]['options']['ResponseContentDisposition'] ?? ''));

        $leaveModel = LeaveRequest::query()->findOrFail($leaveId);
        $storedRef = (string) $leaveModel->attachment_reference;
        $this->assertStringStartsWith('leave-attachments/', $storedRef);
        $this->assertStringNotContainsString('?', $storedRef);
        $this->assertStringNotContainsString('X-Amz-Signature', $storedRef);
        Storage::disk('s3')->assertExists($storedRef);

        // 2. GET /api/leaves/{id} returns fresh 2-hour signed attachment_url and re-signs metadata.attachment.url
        $metadata = is_array($leaveModel->metadata) ? $leaveModel->metadata : [];
        $metadata['attachment']['url'] = "https://attendchain-static.s3.ap-southeast-1.amazonaws.com/{$storedRef}?X-Amz-Signature=stale";
        $leaveModel->forceFill(['metadata' => $metadata])->save();

        $captured = [];
        $showRes = $this->actingWithToken($tokens['student-wei'])
            ->getJson("/api/leaves/{$leaveId}");

        $showRes->assertStatus(200);
        $showData = $this->unwrapEnvelopeData($showRes->json());
        $this->assertSame(7200, $showData['attachment_url_ttl_seconds'] ?? null);
        $this->assertNotEmpty($showData['attachment_url_expires_at'] ?? null);
        $this->assertSigV4TwoHourQuery((string) ($showData['attachment_url'] ?? ''));

        $resignedMetaUrl = (string) ($showData['metadata']['attachment']['url'] ?? '');
        $this->assertSigV4TwoHourQuery($resignedMetaUrl);
        $this->assertStringNotContainsString('X-Amz-Signature=stale', $resignedMetaUrl);
        $this->assertCapturedTwoHourExpirations($captured, 1);

        // 3. GET /api/leaves/{id}/attachment?format=url -> 200 JSON with 2-hour signed URL + no-store
        $captured = [];
        $urlRes = $this->actingWithToken($tokens['student-wei'])
            ->getJson("/api/leaves/{$leaveId}/attachment?format=url");

        $urlRes->assertStatus(200);
        $this->assertStringContainsString('no-store', (string) $urlRes->headers->get('Cache-Control'));
        $urlData = $this->unwrapEnvelopeData($urlRes->json());
        $this->assertTrue((bool) ($urlData['signed'] ?? false));
        $this->assertSame(7200, $urlData['ttl_seconds'] ?? null);
        $this->assertNotEmpty($urlData['expires_at'] ?? null);
        $this->assertSigV4TwoHourQuery((string) ($urlData['url'] ?? ''));
        $this->assertCapturedTwoHourExpirations($captured, 1);
        $this->assertStringContainsString('inline', (string) ($captured[0]['options']['ResponseContentDisposition'] ?? ''));

        // 4. GET /api/leaves/{id}/attachment?redirect=1 -> 302 redirect to 2-hour signed URL + no-store
        $captured = [];
        $redirectRes = $this->actingWithToken($tokens['student-wei'])
            ->get("/api/leaves/{$leaveId}/attachment?redirect=1");

        $redirectRes->assertStatus(302);
        $this->assertStringContainsString('no-store', (string) $redirectRes->headers->get('Cache-Control'));
        $redirectLocation = (string) $redirectRes->headers->get('Location');
        $this->assertSigV4TwoHourQuery($redirectLocation);
        $this->assertStringContainsString('response-content-disposition=', $redirectLocation);
        $this->assertCapturedTwoHourExpirations($captured, 1);

        // 5. Default GET /api/leaves/{id}/attachment -> 200 inline PDF stream
        $streamRes = $this->actingWithToken($tokens['student-wei'])
            ->get("/api/leaves/{$leaveId}/attachment");

        $streamRes->assertStatus(200);
        $this->assertStringContainsString('inline', (string) $streamRes->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $streamRes->headers->get('X-Content-Type-Options'));

        // 6. BOLA enforcement: another student receives 403 BEFORE any temporary URL is signed
        $captured = [];
        $this->actingWithToken($tokens['student-tan'])
            ->getJson("/api/leaves/{$leaveId}/attachment?format=url")
            ->assertStatus(403);

        $this->actingWithToken($tokens['student-tan'])
            ->get("/api/leaves/{$leaveId}/attachment?redirect=1")
            ->assertStatus(403);

        $this->actingWithToken($tokens['student-tan'])
            ->get("/api/leaves/{$leaveId}/attachment")
            ->assertStatus(403);

        $this->assertSame([], $captured);

        // 7. Faculty Admin is authorized to obtain the signed attachment URL
        $this->actingWithToken($tokens['admin'])
            ->getJson("/api/leaves/{$leaveId}/attachment?format=url")
            ->assertStatus(200);
    }

    public function test_leave_request_resource_generates_real_sigv4_url_for_s3_metadata_disk(): void
    {
        $this->configureS3AndSeedTokens();

        // Use real AwsS3V3Adapter with an in-memory PSR-7 http_handler so exists() makes zero network calls
        // while AWS S3Client computes a genuine offline SigV4 pre-signed URL.
        config([
            'filesystems.default' => 'local',
            'attendchain.storage.attachments_disk' => 'local',
            'filesystems.disks.s3.driver' => 's3',
            'filesystems.disks.s3.key' => 'AKIAIOSFODNN7EXAMPLE',
            'filesystems.disks.s3.secret' => 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY',
            'filesystems.disks.s3.region' => 'ap-southeast-1',
            'filesystems.disks.s3.bucket' => 'attendchain-static',
            'filesystems.disks.s3.url' => null,
            'filesystems.disks.s3.endpoint' => null,
            'filesystems.disks.s3.use_path_style_endpoint' => false,
            'filesystems.disks.s3.http_handler' => static fn () => Create::promiseFor(
                new Psr7Response(200, ['Content-Length' => '256', 'Content-Type' => 'application/pdf'])
            ),
        ]);
        Storage::forgetDisk('s3');

        $this->assertInstanceOf(AwsS3V3Adapter::class, Storage::disk('s3')->getAdapter());

        $storage = app(S3MediaStorageService::class);
        $directDetails = $storage->temporarySignedUrlDetails('s3', 'leave-attachments/mc-real.pdf', [
            'ResponseContentDisposition' => 'inline; filename="mc-real.pdf"',
            'ResponseContentType' => 'application/pdf',
        ]);
        $this->assertTrue($directDetails['signed']);
        $this->assertSame(7200, $directDetails['ttl_seconds']);
        $this->assertSigV4TwoHourQuery((string) $directDetails['url']);
        $this->assertStringContainsString('response-content-disposition=', (string) $directDetails['url']);

        $student = Student::query()->where('student_number', '25WMR09801')->firstOrFail();
        $term = AcademicTerm::query()->where('code', '2026-10')->firstOrFail();
        $offering = CourseOffering::query()->where('offering_code', 'BMIT3173-202610')->firstOrFail();

        $leave = LeaveRequest::query()->create([
            'reference_code' => 'LV-SIGV4-9001',
            'student_id' => $student->id,
            'academic_term_id' => $term->id,
            'course_offering_id' => $offering->id,
            'leave_type' => LeaveRequest::TYPE_MEDICAL,
            'start_date' => '2026-12-24',
            'end_date' => '2026-12-24',
            'total_days' => 1,
            'reason' => 'Testing real offline SigV4 generation via LeaveRequestResource.',
            'attachment_name' => 'mc-real.pdf',
            'attachment_reference' => 'leave-attachments/mc-real.pdf',
            'status' => LeaveRequest::STATUS_PENDING,
            'metadata' => [
                'attachment' => [
                    'disk' => 's3',
                    'mime_type' => 'application/pdf',
                    'size_bytes' => 256,
                ],
            ],
        ]);

        $studentUser = User::query()->findOrFail($student->user_id);
        $studentToken = hash('sha256', 's3-presign-sigv4-student');
        $studentUser->forceFill(['api_token_hash' => hash('sha256', $studentToken)])->save();

        $showRes = $this->actingWithToken($studentToken)->getJson("/api/leaves/{$leave->id}");
        $showRes->assertStatus(200);
        $showData = $this->unwrapEnvelopeData($showRes->json());

        $this->assertTrue((bool) ($showData['has_attachment_file'] ?? false));
        $this->assertSame(7200, $showData['attachment_url_ttl_seconds'] ?? null);
        $this->assertNotEmpty($showData['attachment_url_expires_at'] ?? null);

        $attachmentUrl = (string) ($showData['attachment_url'] ?? '');
        $this->assertSigV4TwoHourQuery($attachmentUrl);
        $this->assertStringContainsString('response-content-disposition=', $attachmentUrl);
        $this->assertStringContainsString('inline', $attachmentUrl);
    }

    public function test_user_avatar_upload_persists_canonical_url_and_responds_with_two_hour_signed_url(): void
    {
        $tokens = $this->configureS3AndSeedTokens();
        $captured = [];
        $this->fakeS3WithTwoHourSigner($captured);

        $studentWei = User::query()->where('email', 'student.wei@tarc.edu.my')->firstOrFail();
        $avatarPng = UploadedFile::fake()->createWithContent('avatar.png', $this->validOneByOnePngBytes());

        // 1. Multipart PATCH update persists unsigned canonical_url in DB, responds with 2-hour signed URL
        $patchRes = $this->actingWithToken($tokens['student-wei'])
            ->post("/api/users/{$studentWei->id}", [
                '_method' => 'PATCH',
                'name' => 'Lim Jia Wei',
                'profile_picture' => $avatarPng,
            ], ['Accept' => 'application/json']);

        $patchRes->assertStatus(200);
        $responseAvatarUrl = (string) $patchRes->json('data.profile_picture_url');
        $this->assertSigV4TwoHourQuery($responseAvatarUrl);
        $this->assertCapturedTwoHourExpirations($captured, 1);

        $persistedUrl = (string) $studentWei->fresh()->profile_picture_url;
        $this->assertStringStartsWith(
            'https://attendchain-static.s3.ap-southeast-1.amazonaws.com/profile-pictures/',
            $persistedUrl
        );
        $this->assertStringNotContainsString('?', $persistedUrl);
        $this->assertStringNotContainsString('X-Amz-Signature=', $persistedUrl);

        // 2. GET /api/users/me returns fresh 2-hour signed URL
        $captured = [];
        $meRes = $this->actingWithToken($tokens['student-wei'])->getJson('/api/users/me');
        $meRes->assertStatus(200);
        $meAvatarUrl = (string) $meRes->json('data.profile_picture_url');
        $this->assertSigV4TwoHourQuery($meAvatarUrl);
        $this->assertCapturedTwoHourExpirations($captured, 1);

        // 3. GET /api/users returns 2-hour signed URL for admin listing
        $captured = [];
        $listRes = $this->actingWithToken($tokens['admin'])->getJson('/api/users?search=student.wei');
        $listRes->assertStatus(200);
        $listedAvatarUrl = (string) $listRes->json('data.users.0.profile_picture_url');
        $this->assertSigV4TwoHourQuery($listedAvatarUrl);
        $this->assertCapturedTwoHourExpirations($captured, 1);

        // 4. POST /api/users (admin provisioning with profile_picture PNG) persists canonical URL and returns signed URL
        $captured = [];
        $cohort = Cohort::query()->firstOrFail();
        $provisionAvatar = UploadedFile::fake()->createWithContent('new_student_avatar.png', $this->validOneByOnePngBytes());

        $storeRes = $this->actingWithToken($tokens['admin'])
            ->post('/api/users', [
                'name' => 'Tan Avatar Tester',
                'email' => 'avatar.tester@student.tarc.edu.my',
                'role' => 'student',
                'student_number' => '26WMR19901',
                'cohort_id' => $cohort->id,
                'profile_picture' => $provisionAvatar,
            ], ['Accept' => 'application/json']);

        $storeRes->assertStatus(201);
        $provisionedAvatarUrl = (string) $storeRes->json('data.user.profile_picture_url');
        $this->assertSigV4TwoHourQuery($provisionedAvatarUrl);
        $this->assertCapturedTwoHourExpirations($captured, 1);

        $provisionedUser = User::query()->where('email', 'avatar.tester@student.tarc.edu.my')->firstOrFail();
        $provisionedDbUrl = (string) $provisionedUser->profile_picture_url;
        $this->assertStringStartsWith(
            'https://attendchain-static.s3.ap-southeast-1.amazonaws.com/profile-pictures/',
            $provisionedDbUrl
        );
        $this->assertStringNotContainsString('?', $provisionedDbUrl);
        $this->assertStringNotContainsString('X-Amz-Signature=', $provisionedDbUrl);
    }

    /**
     * @return array<string, string>
     */
    private function configureS3AndSeedTokens(): array
    {
        config([
            'filesystems.default' => 's3',
            'filesystems.disks.s3.driver' => 's3',
            'filesystems.disks.s3.region' => 'ap-southeast-1',
            'filesystems.disks.s3.bucket' => 'attendchain-static',
            'filesystems.disks.s3.url' => null,
            'filesystems.disks.s3.endpoint' => null,
            'filesystems.disks.s3.http_handler' => null,
            'attendchain.storage.attachments_disk' => 's3',
            'attendchain.storage.media_disk' => 's3',
            'attendchain.storage.max_upload_kb' => 10240,
        ]);

        $this->seed(AttendChainModule3Seeder::class);

        $tokens = [];
        foreach ([
            'admin' => 'admin@tarc.edu.my',
            'student-wei' => 'student.wei@tarc.edu.my',
            'student-tan' => 'student.tan@tarc.edu.my',
        ] as $key => $email) {
            $rawToken = hash('sha256', "s3-presign-{$key}");
            User::query()->where('email', $email)->firstOrFail()->forceFill([
                'api_token_hash' => hash('sha256', $rawToken),
            ])->save();
            $tokens[$key] = $rawToken;
        }

        return $tokens;
    }

    /**
     * @param  array<int, array{path: string, expiration: CarbonImmutable, options: array<string, mixed>}>  $captured
     */
    private function fakeS3WithTwoHourSigner(array &$captured): void
    {
        Storage::fake('s3');

        Storage::disk('s3')->buildTemporaryUrlsUsing(
            function (string $path, \DateTimeInterface $expiration, array $options) use (&$captured): string {
                $expiresAt = CarbonImmutable::instance($expiration)->utc();
                $captured[] = [
                    'path' => $path,
                    'expiration' => $expiresAt,
                    'options' => $options,
                ];

                $expiresIn = max(0, (int) round(CarbonImmutable::now('UTC')->diffInSeconds($expiresAt, false)));
                $query = [
                    'X-Amz-Algorithm' => 'AWS4-HMAC-SHA256',
                    'X-Amz-Expires' => $expiresIn,
                    'X-Amz-Signature' => hash('sha256', $path.'|'.$expiresAt->getTimestamp()),
                ];
                if (isset($options['ResponseContentDisposition'])) {
                    $query['response-content-disposition'] = $options['ResponseContentDisposition'];
                }
                if (isset($options['ResponseContentType'])) {
                    $query['response-content-type'] = $options['ResponseContentType'];
                }

                return 'https://attendchain-static.s3.ap-southeast-1.amazonaws.com/'
                    .ltrim($path, '/')
                    .'?'
                    .http_build_query($query);
            }
        );
    }

    private function assertSigV4TwoHourQuery(string $url): void
    {
        $this->assertNotSame('', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertSame('AWS4-HMAC-SHA256', $query['X-Amz-Algorithm'] ?? null, "Missing SigV4 algorithm on {$url}");
        $this->assertNotEmpty($query['X-Amz-Signature'] ?? null, "Missing SigV4 signature on {$url}");

        $expires = (int) ($query['X-Amz-Expires'] ?? 0);
        $this->assertGreaterThanOrEqual(7190, $expires, "X-Amz-Expires too low on {$url}");
        $this->assertLessThanOrEqual(7200, $expires, "X-Amz-Expires exceeded 2h cap on {$url}");
    }

    /**
     * @param  array<int, array{path: string, expiration: CarbonImmutable, options: array<string, mixed>}>  $captured
     */
    private function assertCapturedTwoHourExpirations(array $captured, int $minCount): void
    {
        $this->assertGreaterThanOrEqual($minCount, count($captured));

        $now = CarbonImmutable::now('UTC');
        foreach ($captured as $entry) {
            $diff = (int) round($now->diffInSeconds($entry['expiration'], false));
            $this->assertGreaterThanOrEqual(7190, $diff);
            $this->assertLessThanOrEqual(7200, $diff);
        }
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    private function unwrapEnvelopeData(?array $payload): array
    {
        $this->assertIsArray($payload);

        $inner = $payload['data']['data'] ?? $payload['data'] ?? $payload;
        $this->assertIsArray($inner);

        return $inner;
    }

    private function actingWithToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withClearedAwsEnv(callable $callback): mixed
    {
        $keys = [
            'AWS_ACCESS_KEY_ID',
            'AWS_SECRET_ACCESS_KEY',
            'AWS_SESSION_TOKEN',
            'AWS_PROFILE',
            'AWS_CONTAINER_CREDENTIALS_RELATIVE_URI',
            'AWS_CONTAINER_CREDENTIALS_FULL_URI',
            'AWS_WEB_IDENTITY_TOKEN_FILE',
            'AWS_EC2_METADATA_DISABLED',
        ];

        $previous = [];
        foreach ($keys as $key) {
            $previous[$key] = [
                'getenv' => getenv($key),
                'env' => $_ENV[$key] ?? null,
                'has_env' => array_key_exists($key, $_ENV),
                'server' => $_SERVER[$key] ?? null,
                'has_server' => array_key_exists($key, $_SERVER),
            ];
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }

        putenv('AWS_EC2_METADATA_DISABLED=true');
        $_ENV['AWS_EC2_METADATA_DISABLED'] = 'true';
        $_SERVER['AWS_EC2_METADATA_DISABLED'] = 'true';

        try {
            return $callback();
        } finally {
            foreach ($keys as $key) {
                $state = $previous[$key];
                if ($state['getenv'] === false) {
                    putenv($key);
                } else {
                    putenv($key.'='.$state['getenv']);
                }

                if ($state['has_env']) {
                    $_ENV[$key] = $state['env'];
                } else {
                    unset($_ENV[$key]);
                }

                if ($state['has_server']) {
                    $_SERVER[$key] = $state['server'];
                } else {
                    unset($_SERVER[$key]);
                }
            }
        }
    }

    private function validOneByOnePngBytes(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true
        );
    }
}
