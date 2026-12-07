<?php

namespace Tests\Feature;

use App\Models\CourseOffering;
use App\Models\User;
use Database\Seeders\AttendChainModule3Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Transport\SesV2Transport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use Tests\TestCase;

class AwsSesAndS3ConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_ses_v2_http_mailer_resolves_with_ap_southeast_1_and_identity_arn(): void
    {
        $identityArn = 'arn:aws:ses:ap-southeast-1:140023387587:identity/attendchain-noreply@samsam123.name.my';

        config([
            'mail.mailers.ses-v2.transport' => 'ses-v2',
            'mail.mailers.ses-v2.options' => ['FromEmailAddressIdentityArn' => $identityArn],
            'mail.from.address' => 'attendchain-noreply@samsam123.name.my',
            'services.ses.key' => 'test-ses-access-key',
            'services.ses.secret' => 'test-ses-secret-key',
            'services.ses.region' => 'ap-southeast-1',
        ]);

        Mail::purge('ses-v2');

        $transport = Mail::mailer('ses-v2')->getSymfonyTransport();

        $this->assertSame('ses-v2', config('mail.mailers.ses-v2.transport'));
        $this->assertInstanceOf(SesV2Transport::class, $transport);
        $this->assertSame('ap-southeast-1', $transport->ses()->getRegion());
        $this->assertSame($identityArn, $transport->getOptions()['FromEmailAddressIdentityArn'] ?? null);
    }

    public function test_s3_disk_adapter_builds_with_attendchain_static_and_ap_southeast_1(): void
    {
        $this->assertSame('attendchain-static', config('filesystems.disks.s3.bucket'));
        $this->assertSame('ap-southeast-1', config('filesystems.disks.s3.region'));
        $this->assertTrue(class_exists(AwsS3V3Adapter::class));

        $disk = Storage::build([
            'driver' => 's3',
            'key' => 'test-s3-access-key',
            'secret' => 'test-s3-secret-key',
            'region' => 'ap-southeast-1',
            'bucket' => 'attendchain-static',
        ]);

        $this->assertInstanceOf(AwsS3V3Adapter::class, $disk->getAdapter());
    }

    public function test_leave_attachments_upload_and_stream_on_s3_disk(): void
    {
        config([
            'services.api_jwt_secret' => str_repeat('b', 64),
            'attendchain.integration.mode' => 'auto',
            'attendchain.integration.modules.attendance.enabled' => false,
            'attendchain.mail.mailer' => 'array',
            'filesystems.default' => 's3',
            'attendchain.storage.attachments_disk' => 's3',
        ]);

        $this->seed(AttendChainModule3Seeder::class);

        $rawToken = hash('sha256', 'test-s3-student-wei');
        User::where('email', 'student.wei@tarc.edu.my')->firstOrFail()->forceFill([
            'api_token_hash' => hash('sha256', $rawToken),
        ])->save();

        Storage::fake('s3');

        $offering = CourseOffering::query()->where('offering_code', 'BMIT3173-202610')->firstOrFail();
        $file = UploadedFile::fake()->create('clinic_note.pdf', 64, 'application/pdf');

        $uploadResponse = $this->withToken($rawToken)
            ->post('/api/leaves', [
                'course_offering_id' => $offering->id,
                'leave_type' => 'medical',
                'start_date' => '2026-12-18',
                'end_date' => '2026-12-18',
                'reason' => 'Testing leave attachment persistence on S3 disk.',
                'attachment' => $file,
            ], ['Accept' => 'application/json']);

        $uploadResponse->assertStatus(201);
        $payload = $uploadResponse->json();
        $data = $payload['data']['data'] ?? $payload['data'] ?? $payload;

        $this->assertTrue((bool) ($data['has_attachment_file'] ?? false));
        $this->assertSame('s3', $data['metadata']['attachment']['disk'] ?? null);
        $path = (string) ($data['attachment_reference'] ?? '');
        $this->assertStringStartsWith('leave-attachments/', $path);
        Storage::disk('s3')->assertExists($path);

        $leaveId = (int) $data['id'];
        $downloadResponse = $this->withToken($rawToken)
            ->get("/api/leaves/{$leaveId}/attachment");

        $downloadResponse->assertStatus(200);
        $this->assertStringContainsString('inline', (string) $downloadResponse->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $downloadResponse->headers->get('X-Content-Type-Options'));
    }

    public function test_media_upload_accepts_valid_image_and_pdf_and_streams_inline_from_s3(): void
    {
        $token = $this->configureS3AndIssueStudentToken();
        Storage::fake('s3');

        // 1. Real 1x1 PNG image -> defaults to images/
        $png = UploadedFile::fake()->createWithContent('campus_photo.png', $this->validOneByOnePngBytes());
        $imgRes = $this->withToken($token)
            ->post('/api/media/upload', ['file' => $png], ['Accept' => 'application/json']);

        $imgRes->assertStatus(201);
        $imgPayload = $imgRes->json();
        $imgData = $imgPayload['data']['data'] ?? $imgPayload['data'] ?? $imgPayload;

        $this->assertSame('s3', $imgData['disk'] ?? null);
        $this->assertSame('image', $imgData['category'] ?? null);
        $this->assertSame('png', $imgData['extension'] ?? null);
        $this->assertSame(10485760, $imgData['max_size_bytes'] ?? null);
        $imgPath = (string) ($imgData['path'] ?? '');
        $this->assertStringStartsWith('images/', $imgPath);
        Storage::disk('s3')->assertExists($imgPath);

        $streamImg = $this->withToken($token)->get('/api/media/file?path='.urlencode($imgPath));
        $streamImg->assertStatus(200);
        $this->assertSame('nosniff', $streamImg->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('inline', (string) $streamImg->headers->get('Content-Disposition'));

        // 2. Real PDF content with valid %PDF- magic bytes -> defaults to pdfs/
        $pdf = UploadedFile::fake()->createWithContent(
            'attendance_report.pdf',
            "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF"
        );
        $pdfRes = $this->withToken($token)
            ->post('/api/media/upload', ['file' => $pdf], ['Accept' => 'application/json']);

        $pdfRes->assertStatus(201);
        $pdfPayload = $pdfRes->json();
        $pdfData = $pdfPayload['data']['data'] ?? $pdfPayload['data'] ?? $pdfPayload;

        $this->assertSame('s3', $pdfData['disk'] ?? null);
        $this->assertSame('pdf', $pdfData['category'] ?? null);
        $this->assertSame('pdf', $pdfData['extension'] ?? null);
        $pdfPath = (string) ($pdfData['path'] ?? '');
        $this->assertStringStartsWith('pdfs/', $pdfPath);
        Storage::disk('s3')->assertExists($pdfPath);

        $streamPdf = $this->withToken($token)->get('/api/media/file?path='.urlencode($pdfPath));
        $streamPdf->assertStatus(200);
        $this->assertSame('nosniff', $streamPdf->headers->get('X-Content-Type-Options'));
    }

    public function test_media_upload_enforces_10mb_server_side_size_limit(): void
    {
        $token = $this->configureS3AndIssueStudentToken();
        Storage::fake('s3');

        // Exactly 10 MB (10240 KB) should succeed
        $exactTenMb = UploadedFile::fake()->create('exact_10mb.pdf', 10240, 'application/pdf');
        $okRes = $this->withToken($token)
            ->post('/api/media/upload', ['file' => $exactTenMb], ['Accept' => 'application/json']);
        $okRes->assertStatus(201);

        // Over 10 MB (10241 KB) must be rejected with 422
        $overTenMb = UploadedFile::fake()->create('too_large.pdf', 10241, 'application/pdf');
        $failRes = $this->withToken($token)
            ->post('/api/media/upload', ['file' => $overTenMb], ['Accept' => 'application/json']);
        $failRes->assertStatus(422);
    }

    public function test_media_upload_rejects_disallowed_file_types_spoofed_magic_bytes_and_folder_mismatch(): void
    {
        $token = $this->configureS3AndIssueStudentToken();
        Storage::fake('s3');

        // 1. Disallowed executable/script/SVG file types
        $svg = UploadedFile::fake()->createWithContent('xss.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->withToken($token)
            ->post('/api/media/upload', ['file' => $svg], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $php = UploadedFile::fake()->createWithContent('shell.php', '<?php system("id"); ?>');
        $this->withToken($token)
            ->post('/api/media/upload', ['file' => $php], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // 2. Spoofed extension/MIME with non-PDF magic bytes
        $spoofedPdf = UploadedFile::fake()->createWithContent('malicious.pdf', '<?php echo "not a pdf"; ?>');
        $this->withToken($token)
            ->post('/api/media/upload', ['file' => $spoofedPdf], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // 3. Spoofed JPEG extension with HTML content
        $spoofedJpg = UploadedFile::fake()->createWithContent('fake.jpg', '<html><body>spoofed</body></html>');
        $this->withToken($token)
            ->post('/api/media/upload', ['file' => $spoofedJpg], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // 4. Folder type enforcement: uploading a valid PDF into an image-only folder must fail
        $validPdf = UploadedFile::fake()->createWithContent('doc.pdf', "%PDF-1.4\n%%EOF");
        $this->withToken($token)
            ->post('/api/media/upload', [
                'file' => $validPdf,
                'folder' => 'profile-pictures',
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->withToken($token)
            ->post('/api/media/upload', [
                'file' => $validPdf,
                'folder' => 'images',
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_media_stream_blocks_path_traversal_and_private_leave_attachments(): void
    {
        $token = $this->configureS3AndIssueStudentToken();
        Storage::fake('s3');
        Storage::disk('s3')->put('leave-attachments/private-mc.pdf', "%PDF-1.4\n%%EOF");

        // Must never bypass Module 3 BOLA for leave-attachments/
        $this->withToken($token)
            ->get('/api/media/file?path=leave-attachments/private-mc.pdf')
            ->assertStatus(403);

        // Path traversal must be rejected
        $this->withToken($token)
            ->get('/api/media/file?path=images/../.env')
            ->assertStatus(403);

        $this->withToken($token)
            ->get('/api/media/file?path=../config/app.php')
            ->assertStatus(403);
    }

    public function test_user_profile_picture_upload_stores_image_on_s3_and_enforces_10mb_and_image_type(): void
    {
        $token = $this->configureS3AndIssueStudentToken();
        Storage::fake('s3');

        $studentUser = User::where('email', 'student.wei@tarc.edu.my')->firstOrFail();

        // Valid PNG avatar uploaded via multipart PATCH (_method=PATCH)
        $avatar = UploadedFile::fake()->createWithContent('avatar.png', $this->validOneByOnePngBytes());
        $updateRes = $this->withToken($token)
            ->post("/api/users/{$studentUser->id}", [
                '_method' => 'PATCH',
                'name' => 'Lim Jia Wei',
                'profile_picture' => $avatar,
            ], ['Accept' => 'application/json']);

        $updateRes->assertStatus(200);
        $studentUser->refresh();
        $this->assertNotNull($studentUser->profile_picture_url);
        $this->assertStringContainsString('profile-pictures/', (string) $studentUser->profile_picture_url);

        $storedFiles = Storage::disk('s3')->files('profile-pictures');
        $this->assertCount(1, $storedFiles);

        // Reject PDF for profile_picture (images only)
        $pdf = UploadedFile::fake()->createWithContent('not_avatar.pdf', "%PDF-1.4\n%%EOF");
        $this->withToken($token)
            ->post("/api/users/{$studentUser->id}", [
                '_method' => 'PATCH',
                'profile_picture' => $pdf,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // Reject > 10 MB image for profile_picture
        $oversizedImg = UploadedFile::fake()->create('huge_avatar.png', 10241, 'image/png');
        $this->withToken($token)
            ->post("/api/users/{$studentUser->id}", [
                '_method' => 'PATCH',
                'profile_picture' => $oversizedImg,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_leave_attachment_accepts_up_to_10mb_on_s3_and_rejects_oversized_or_spoofed_files(): void
    {
        $token = $this->configureS3AndIssueStudentToken();
        Storage::fake('s3');

        $offering = CourseOffering::query()->where('offering_code', 'BMIT3173-202610')->firstOrFail();

        // 10 MB (10240 KB) PDF attachment succeeds
        $tenMbPdf = UploadedFile::fake()->create('mc_10mb.pdf', 10240, 'application/pdf');
        $okRes = $this->withToken($token)
            ->post('/api/leaves', [
                'course_offering_id' => $offering->id,
                'leave_type' => 'medical',
                'start_date' => '2026-12-21',
                'end_date' => '2026-12-21',
                'reason' => 'Valid 10MB medical certificate PDF stored on S3.',
                'attachment' => $tenMbPdf,
            ], ['Accept' => 'application/json']);

        $okRes->assertStatus(201);

        // Over 10 MB (10241 KB) fails with 422
        $overTenMb = UploadedFile::fake()->create('mc_oversized.pdf', 10241, 'application/pdf');
        $this->withToken($token)
            ->post('/api/leaves', [
                'course_offering_id' => $offering->id,
                'leave_type' => 'medical',
                'start_date' => '2026-12-22',
                'end_date' => '2026-12-22',
                'reason' => 'Oversized medical certificate must be rejected.',
                'attachment' => $overTenMb,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // Spoofed PHP payload disguised as PDF fails with 422
        $spoofed = UploadedFile::fake()->createWithContent('spoofed.pdf', '<?php echo "evil"; ?>');
        $this->withToken($token)
            ->post('/api/leaves', [
                'course_offering_id' => $offering->id,
                'leave_type' => 'medical',
                'start_date' => '2026-12-23',
                'end_date' => '2026-12-23',
                'reason' => 'Spoofed file signature must be rejected.',
                'attachment' => $spoofed,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    private function configureS3AndIssueStudentToken(): string
    {
        config([
            'services.api_jwt_secret' => str_repeat('b', 64),
            'attendchain.integration.mode' => 'auto',
            'attendchain.integration.modules.attendance.enabled' => false,
            'attendchain.mail.mailer' => 'array',
            'filesystems.default' => 's3',
            'attendchain.storage.attachments_disk' => 's3',
            'attendchain.storage.media_disk' => 's3',
            'attendchain.storage.max_upload_kb' => 10240,
        ]);

        $this->seed(AttendChainModule3Seeder::class);

        $rawToken = hash('sha256', 'test-s3-student-wei-media');
        User::where('email', 'student.wei@tarc.edu.my')->firstOrFail()->forceFill([
            'api_token_hash' => hash('sha256', $rawToken),
        ])->save();

        return $rawToken;
    }

    private function validOneByOnePngBytes(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true
        );
    }
}
