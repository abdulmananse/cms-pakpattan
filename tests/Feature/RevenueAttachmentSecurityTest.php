<?php

namespace Tests\Feature;

use App\Enums\RevenueComplaintStatus;
use App\Models\Permission;
use App\Models\RevenueComplaint;
use App\Models\RevenueComplaintAttachment;
use App\Models\RevenueComplaintLog;
use App\Models\Role;
use App\Models\User;
use App\Services\Revenue\RevenueAttachmentStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RevenueAttachmentSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $revenueAdmin;
    protected User $officerA;
    protected User $officerB;
    protected User $officerC;
    protected User $unrelatedRevenueOfficer;
    protected User $regularDeptUser;
    protected User $complainantUser;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');

        $perms = [
            'Land Revenue Matters Access',
            'Land Revenue Matters Dashboard',
            'Land Revenue Matters Create',
            'Land Revenue Matters Forward',
            'Land Revenue Matters Send Back',
            'Land Revenue Matters Comment',
            'Land Revenue Matters Close',
            'Land Revenue Matters Reopen',
            'Land Revenue Matters View All',
            'Land Revenue Matters Search',
            'Dashboard',
        ];

        foreach ($perms as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }

        $superAdminRole = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $revenueRole = Role::firstOrCreate(['name' => 'Revenue Department', 'guard_name' => 'web']);
        $revenueAdminRole = Role::firstOrCreate(['name' => 'Revenue Department Admin', 'guard_name' => 'web']);
        $deptRole = Role::firstOrCreate(['name' => 'Department', 'guard_name' => 'web']);
        $complainantRole = Role::firstOrCreate(['name' => 'Complainant', 'guard_name' => 'web']);

        $superAdminRole->syncPermissions($perms);
        $revenueRole->syncPermissions([
            'Land Revenue Matters Access',
            'Land Revenue Matters Dashboard',
            'Land Revenue Matters Create',
            'Land Revenue Matters Forward',
            'Land Revenue Matters Send Back',
            'Land Revenue Matters Comment',
            'Land Revenue Matters Close',
            'Land Revenue Matters Reopen',
            'Land Revenue Matters Search',
        ]);
        $revenueAdminRole->syncPermissions([
            'Land Revenue Matters Access',
            'Land Revenue Matters Dashboard',
            'Land Revenue Matters Create',
            'Land Revenue Matters Forward',
            'Land Revenue Matters Send Back',
            'Land Revenue Matters Comment',
            'Land Revenue Matters Close',
            'Land Revenue Matters Reopen',
            'Land Revenue Matters View All',
            'Land Revenue Matters Search',
        ]);
        $deptRole->syncPermissions(['Dashboard']);

        $this->superAdmin = $this->makeUser('Super Admin', 'sa_rev_sec', $superAdminRole, 'DC');
        $this->revenueAdmin = $this->makeUser('Revenue Admin', 'rev_admin_sec', $revenueAdminRole, 'ADC Revenue');
        $this->officerA = $this->makeUser('Officer A', 'rev_off_a', $revenueRole, 'AC Pakpattan');
        $this->officerB = $this->makeUser('Officer B', 'rev_off_b', $revenueRole, 'Tehsildar');
        $this->officerC = $this->makeUser('Officer C', 'rev_off_c', $revenueRole, 'Naib Tehsildar');
        $this->unrelatedRevenueOfficer = $this->makeUser('Unrelated Officer', 'rev_off_u', $revenueRole, 'Patwari');
        $this->regularDeptUser = $this->makeUser('CMS Dept User', 'cms_dept_sec', $deptRole, 'Officer');
        $this->complainantUser = $this->makeUser('Citizen User', '3520211111111', $complainantRole);
    }

    protected function makeUser(string $name, string $username, Role $role, ?string $designation = null): User
    {
        $user = User::create([
            'name' => $name,
            'username' => $username,
            'email' => $username . '@example.test',
            'password' => Hash::make('password123'),
            'role' => $role->name,
            'designation' => $designation,
            'is_active' => 1,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_new_uploads_for_all_revenue_categories_are_stored_privately_and_views_use_authenticated_routes(): void
    {
        // 1. Initial complaint attachment
        $this->actingAs($this->officerA)->post(route('revenue-matters.complaints.store'), [
            'citizen_name' => 'Muhammad Akram',
            'subject' => 'Khasra Mutation Inquiry',
            'description' => 'Initial petition with supporting scan.',
            'tehsil' => 'Pakpattan',
            'attachments' => [
                UploadedFile::fake()->image('initial_fard.jpg'),
            ],
        ])->assertRedirect();

        $complaint = RevenueComplaint::firstOrFail();

        // 2. Forwarding attachment (officerA -> officerB)
        $this->actingAs($this->officerA)->post(route('revenue-matters.complaints.forward', $complaint), [
            'recipient_id' => $this->officerB->id,
            'instructions' => 'Verify mutation record and submit report.',
            'attachments' => [
                UploadedFile::fake()->create('forward_memo.pdf', 120, 'application/pdf'),
            ],
        ])->assertRedirect(route('revenue-matters.complaints.show', $complaint));

        // 3. Progress comment attachment (by officerB)
        $this->actingAs($this->officerB)->post(route('revenue-matters.complaints.comment', $complaint), [
            'comment' => 'Field verification in progress.',
            'attachments' => [
                UploadedFile::fake()->image('field_photo.png'),
            ],
        ])->assertRedirect(route('revenue-matters.complaints.show', $complaint));

        // 4. Send-back attachment (officerB -> officerA)
        $this->actingAs($this->officerB)->post(route('revenue-matters.complaints.sendBack', $complaint), [
            'report' => 'Field inquiry report attached.',
            'attachments' => [
                UploadedFile::fake()->create('inquiry_report.pdf', 150, 'application/pdf'),
            ],
        ])->assertRedirect(route('revenue-matters.complaints.show', $complaint));

        // 5. Closing attachment (by officerA)
        $this->actingAs($this->officerA)->post(route('revenue-matters.complaints.close', $complaint), [
            'closing_comments' => 'Mutation corrected and complaint resolved.',
            'attachment' => UploadedFile::fake()->create('closing_order.pdf', 90, 'application/pdf'),
        ])->assertRedirect(route('revenue-matters.complaints.show', $complaint));

        $attachments = $complaint->attachments()->get();
        $this->assertCount(5, $attachments);
        $this->assertEqualsCanonicalizing(
            ['initial', 'forwarding', 'comment', 'send_back', 'closing'],
            $attachments->pluck('attachment_type')->all()
        );

        // Every uploaded file is strictly on private (local) disk under revenue-matters/private/{id}/{cat}/ and NEVER on public disk
        foreach ($attachments as $att) {
            $this->assertStringStartsWith(
                RevenueAttachmentStorage::PRIVATE_ROOT . '/' . $complaint->id . '/' . $att->attachment_type . '/',
                $att->file_path
            );
            Storage::disk('local')->assertExists($att->file_path);
            Storage::disk('public')->assertMissing($att->file_path);
        }
        $this->assertSame([], Storage::disk('public')->allFiles());

        // Show view (including timeline partial) uses authenticated download routes and exposes ZERO public storage URLs
        $html = $this->actingAs($this->officerA)
            ->get(route('revenue-matters.complaints.show', $complaint))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('/storage/revenue-matters/', $html);
        foreach ($attachments as $att) {
            $this->assertStringContainsString($att->downloadUrl($complaint), $html);
        }
    }

    public function test_download_authorization_guest_redirect_idor_protection_and_security_headers(): void
    {
        // Complaint 1: created by officerA, forwarded to officerB, then forwarded to officerC
        $this->actingAs($this->officerA)->post(route('revenue-matters.complaints.store'), [
            'citizen_name' => 'Citizen One',
            'subject' => 'Demarcation Case 1',
            'description' => 'Details 1',
            'attachments' => [UploadedFile::fake()->image('c1_initial.jpg')],
        ])->assertRedirect();

        $complaint1 = RevenueComplaint::firstOrFail();

        $this->actingAs($this->officerA)->post(route('revenue-matters.complaints.forward', $complaint1), [
            'recipient_id' => $this->officerB->id,
            'instructions' => 'Forward to B.',
            'attachments' => [UploadedFile::fake()->create('c1_forward.pdf', 100, 'application/pdf')],
        ])->assertRedirect();

        $this->actingAs($this->officerB)->post(route('revenue-matters.complaints.forward', $complaint1), [
            'recipient_id' => $this->officerC->id,
            'instructions' => 'Forward to C.',
        ])->assertRedirect();

        // Complaint 2: created by unrelatedRevenueOfficer
        $this->actingAs($this->unrelatedRevenueOfficer)->post(route('revenue-matters.complaints.store'), [
            'citizen_name' => 'Citizen Two',
            'subject' => 'Separate Case 2',
            'description' => 'Details 2',
            'attachments' => [UploadedFile::fake()->create('c2_doc.pdf', 100, 'application/pdf')],
        ])->assertRedirect();

        $complaint2 = RevenueComplaint::where('id', '!=', $complaint1->id)->firstOrFail();

        $c1InitialImg = $complaint1->attachments()->where('attachment_type', 'initial')->firstOrFail();
        $c1ForwardPdf = $complaint1->attachments()->where('attachment_type', 'forwarding')->firstOrFail();
        $c2Doc = $complaint2->attachments()->firstOrFail();

        // 1. Guest is redirected to login
        auth()->logout();
        $this->get(route('revenue-matters.complaints.attachments.show', [$complaint1, $c1InitialImg->id]))
            ->assertRedirect(route('login'));

        // 2. Authorized users (creator A, historical participant B, current holder C, Revenue Admin, Super Admin) can download BOTH initial and forwarding attachments
        foreach ([$this->officerA, $this->officerB, $this->officerC, $this->revenueAdmin, $this->superAdmin] as $authorized) {
            $imgResp = $this->actingAs($authorized)
                ->get(route('revenue-matters.complaints.attachments.show', [$complaint1, $c1InitialImg->id, 'inline' => 1]));
            $imgResp->assertOk();
            $imgResp->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('no-store', (string) $imgResp->headers->get('Cache-Control'));
            $this->assertStringStartsWith('inline;', (string) $imgResp->headers->get('Content-Disposition'));

            // PDF MUST force attachment disposition even when ?inline=1 is requested
            $pdfResp = $this->actingAs($authorized)
                ->get(route('revenue-matters.complaints.attachments.show', [$complaint1, $c1ForwardPdf->id, 'inline' => 1]));
            $pdfResp->assertOk();
            $pdfResp->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringStartsWith('attachment;', (string) $pdfResp->headers->get('Content-Disposition'));
        }

        // 3. Unauthorized users (unrelated Revenue officer, regular CMS Dept user, Complainant) receive 403
        foreach ([$this->unrelatedRevenueOfficer, $this->regularDeptUser, $this->complainantUser] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->get(route('revenue-matters.complaints.attachments.show', [$complaint1, $c1InitialImg->id]))
                ->assertForbidden();
            $this->actingAs($unauthorized)
                ->get(route('revenue-matters.complaints.attachments.show', [$complaint1, $c1ForwardPdf->id]))
                ->assertForbidden();
        }

        // 4. Cross-complaint attachment ID manipulation (IDOR) returns 404 even for Super Admin and Revenue Admin
        $this->actingAs($this->superAdmin)
            ->get(route('revenue-matters.complaints.attachments.show', [$complaint2, $c1InitialImg->id]))
            ->assertNotFound();
        $this->actingAs($this->revenueAdmin)
            ->get(route('revenue-matters.complaints.attachments.show', [$complaint1, $c2Doc->id]))
            ->assertNotFound();
        $this->actingAs($this->unrelatedRevenueOfficer)
            ->get(route('revenue-matters.complaints.attachments.show', [$complaint2, $c1InitialImg->id]))
            ->assertNotFound();

        // 5. Log-to-complaint mismatch integrity check returns 404
        $c2Log = $complaint2->logs()->firstOrFail();
        $c1InitialImg->update(['revenue_complaint_log_id' => $c2Log->id]);
        $this->actingAs($this->superAdmin)
            ->get(route('revenue-matters.complaints.attachments.show', [$complaint1, $c1InitialImg->id]))
            ->assertNotFound();
    }

    public function test_unsafe_mime_uploads_path_traversal_and_unicode_filenames_are_handled_safely(): void
    {
        // 1. Unsafe MIME uploads (HTML, SVG, PHP) are rejected by validation and store zero files
        $this->actingAs($this->officerA)->post(route('revenue-matters.complaints.store'), [
            'citizen_name' => 'Test Citizen',
            'subject' => 'Unsafe Upload Attempt',
            'description' => 'Should fail validation.',
            'attachments' => [
                UploadedFile::fake()->createWithContent('payload.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            ],
        ])->assertSessionHasErrors('attachments.0');

        $this->actingAs($this->officerA)->post(route('revenue-matters.complaints.store'), [
            'citizen_name' => 'Test Citizen',
            'subject' => 'Unsafe HTML Upload Attempt',
            'description' => 'Should fail validation.',
            'attachments' => [
                UploadedFile::fake()->createWithContent('evil.html', '<html><script>alert(1)</script></html>'),
            ],
        ])->assertSessionHasErrors('attachments.0');

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, RevenueComplaint::count());

        // 2. Unicode / Urdu filenames upload and download safely with RFC 5987 filename* + ASCII fallback
        $this->actingAs($this->officerA)->post(route('revenue-matters.complaints.store'), [
            'citizen_name' => 'اکرم علی',
            'subject' => 'فرد ملکیت',
            'description' => 'Urdu evidence attachments.',
            'attachments' => [
                UploadedFile::fake()->create('فرد ملکیت رپورٹ.pdf', 100, 'application/pdf'),
                UploadedFile::fake()->image('نقشہ تصویر.jpg'),
            ],
        ])->assertRedirect();

        $complaint = RevenueComplaint::firstOrFail();
        $urduPdf = $complaint->attachments()->where('original_name', 'like', '%.pdf')->firstOrFail();
        $urduImg = $complaint->attachments()->where('original_name', 'like', '%.jpg')->firstOrFail();

        $pdfResp = $this->actingAs($this->officerA)
            ->get(route('revenue-matters.complaints.attachments.show', [$complaint, $urduPdf->id, 'inline' => 1]));
        $pdfResp->assertOk();
        $pdfDisp = (string) $pdfResp->headers->get('Content-Disposition');
        $this->assertStringStartsWith('attachment;', $pdfDisp);
        $this->assertStringContainsString("filename*=utf-8''", strtolower($pdfDisp));
        $this->assertStringContainsString('.pdf', $pdfDisp);

        $imgResp = $this->actingAs($this->officerA)
            ->get(route('revenue-matters.complaints.attachments.show', [$complaint, $urduImg->id, 'inline' => 1]));
        $imgResp->assertOk();
        $imgDisp = (string) $imgResp->headers->get('Content-Disposition');
        $this->assertStringStartsWith('inline;', $imgDisp);
        $this->assertStringContainsString("filename*=utf-8''", strtolower($imgDisp));

        // 3. Path traversal / namespace escape attempts in DB file_path return 404
        foreach ([
            'revenue-matters/private/../../.env',
            '../.env',
            '/etc/passwd',
            'revenue-matters\\private\\test.pdf',
            'verification-attachments/1/file.jpg',
        ] as $tamperedPath) {
            $urduPdf->update(['file_path' => $tamperedPath]);
            $this->actingAs($this->superAdmin)
                ->get(route('revenue-matters.complaints.attachments.show', [$complaint, $urduPdf->id]))
                ->assertNotFound();
        }
    }

    public function test_failed_database_insert_cleans_up_newly_stored_private_files(): void
    {
        // A. Failure during initial complaint store on 2nd attachment insert
        $attempt = 0;
        RevenueComplaintAttachment::creating(function () use (&$attempt) {
            $attempt++;
            if ($attempt === 2) {
                throw new \RuntimeException('Simulated DB failure on 2nd initial attachment');
            }
        });

        try {
            $this->actingAs($this->officerA)->post(route('revenue-matters.complaints.store'), [
                'citizen_name' => 'Rollback Test',
                'subject' => 'DB Failure Rollback',
                'description' => 'Must clean up both stored private files.',
                'attachments' => [
                    UploadedFile::fake()->image('file_one.jpg'),
                    UploadedFile::fake()->create('file_two.pdf', 100, 'application/pdf'),
                ],
            ])->assertStatus(500);
        } finally {
            RevenueComplaintAttachment::flushEventListeners();
        }

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, RevenueComplaint::count());
        $this->assertSame(0, RevenueComplaintAttachment::count());

        // B. Failure during forwarding attachment insert cleans up forwarding files and preserves complaint custody
        $complaint = RevenueComplaint::create([
            'citizen_name' => 'Forward Rollback Test',
            'subject' => 'Forward Failure',
            'description' => 'Test',
            'creator_id' => $this->officerA->id,
            'current_holder_id' => $this->officerA->id,
            'custody_stack' => [$this->officerA->id],
            'status' => RevenueComplaintStatus::OPEN,
        ]);

        RevenueComplaintAttachment::creating(function () {
            throw new \RuntimeException('Simulated DB failure on forwarding attachment');
        });

        try {
            $this->actingAs($this->officerA)->post(route('revenue-matters.complaints.forward', $complaint), [
                'recipient_id' => $this->officerB->id,
                'instructions' => 'Forwarding that will fail in DB.',
                'attachments' => [
                    UploadedFile::fake()->create('fwd_fail.pdf', 80, 'application/pdf'),
                ],
            ])->assertStatus(500);
        } finally {
            RevenueComplaintAttachment::flushEventListeners();
        }

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertEquals($this->officerA->id, (int) $complaint->fresh()->current_holder_id);
        $this->assertSame(0, RevenueComplaintAttachment::count());
    }

    public function test_existing_attachment_migration_dry_run_execute_idempotency_failure_safety_and_cleanup(): void
    {
        $complaint = RevenueComplaint::create([
            'citizen_name' => 'Legacy Citizen',
            'subject' => 'Legacy Public Attachments',
            'description' => 'Migrating old files.',
            'creator_id' => $this->officerA->id,
            'current_holder_id' => $this->officerB->id,
            'custody_stack' => [$this->officerA->id, $this->officerB->id],
            'status' => RevenueComplaintStatus::IN_PROCESS,
        ]);

        $initLog = RevenueComplaintLog::create([
            'revenue_complaint_id' => $complaint->id,
            'user_id' => $this->officerA->id,
            'action' => 'created',
            'comments' => 'Created.',
        ]);
        $fwdLog = RevenueComplaintLog::create([
            'revenue_complaint_id' => $complaint->id,
            'user_id' => $this->officerA->id,
            'action' => 'forwarded',
            'from_user_id' => $this->officerA->id,
            'to_user_id' => $this->officerB->id,
            'comments' => 'Forwarded.',
        ]);

        $initBytes = "%PDF-1.4\nLegacy initial attachment content 123456\n%%EOF";
        $fwdBytes = "%PDF-1.4\nLegacy forwarding attachment content 987654\n%%EOF";
        $closeBytes = "%PDF-1.4\nLegacy closing attachment with storage prefix\n%%EOF";

        $pubInitPath = 'revenue-matters/complaints/legacy_init_abc.pdf';
        $pubFwdPath = 'revenue-matters/forwarding/legacy_fwd_xyz.pdf';
        $pubClosePath = 'revenue-matters/closing/legacy_close_999.pdf';

        Storage::disk('public')->put($pubInitPath, $initBytes);
        Storage::disk('public')->put($pubFwdPath, $fwdBytes);
        Storage::disk('public')->put($pubClosePath, $closeBytes);

        $attInit = RevenueComplaintAttachment::create([
            'revenue_complaint_id' => $complaint->id,
            'revenue_complaint_log_id' => $initLog->id,
            'user_id' => $this->officerA->id,
            'file_path' => $pubInitPath,
            'original_name' => 'legacy_init.pdf',
            'file_size' => strlen($initBytes),
            'mime_type' => 'application/pdf',
            'attachment_type' => 'initial',
        ]);

        $attFwd = RevenueComplaintAttachment::create([
            'revenue_complaint_id' => $complaint->id,
            'revenue_complaint_log_id' => $fwdLog->id,
            'user_id' => $this->officerA->id,
            'file_path' => $pubFwdPath,
            'original_name' => 'legacy_fwd.pdf',
            'file_size' => strlen($fwdBytes),
            'mime_type' => 'application/pdf',
            'attachment_type' => 'forwarding',
        ]);

        // Simulate varied legacy path format with accidental leading 'storage/' prefix
        $attClose = RevenueComplaintAttachment::create([
            'revenue_complaint_id' => $complaint->id,
            'revenue_complaint_log_id' => $fwdLog->id,
            'user_id' => $this->officerB->id,
            'file_path' => 'storage/' . $pubClosePath,
            'original_name' => 'legacy_close.pdf',
            'file_size' => strlen($closeBytes),
            'mime_type' => 'application/pdf',
            'attachment_type' => 'closing',
        ]);

        // Record pointing to a missing file
        $attMissing = RevenueComplaintAttachment::create([
            'revenue_complaint_id' => $complaint->id,
            'revenue_complaint_log_id' => $initLog->id,
            'user_id' => $this->officerA->id,
            'file_path' => 'revenue-matters/complaints/does_not_exist.pdf',
            'original_name' => 'missing.pdf',
            'file_size' => 100,
            'mime_type' => 'application/pdf',
            'attachment_type' => 'initial',
        ]);

        // 1. DRY-RUN (default, no flags): changes ZERO files and ZERO DB records
        $exitDry = Artisan::call('revenue:migrate-attachments');
        $this->assertSame(0, $exitDry);
        $this->assertSame([], Storage::disk('local')->allFiles());
        Storage::disk('public')->assertExists($pubInitPath);
        Storage::disk('public')->assertExists($pubFwdPath);
        Storage::disk('public')->assertExists($pubClosePath);
        $this->assertSame($pubInitPath, $attInit->fresh()->file_path);
        $this->assertSame($pubFwdPath, $attFwd->fresh()->file_path);
        $this->assertSame('storage/' . $pubClosePath, $attClose->fresh()->file_path);

        // Pre-migration authenticated download still works for authorized user, denied for unauthorized
        $this->actingAs($this->officerA)
            ->get(route('revenue-matters.complaints.attachments.show', [$complaint, $attInit->id]))
            ->assertOk();
        $this->actingAs($this->unrelatedRevenueOfficer)
            ->get(route('revenue-matters.complaints.attachments.show', [$complaint, $attInit->id]))
            ->assertForbidden();

        // 2. FAILED MIGRATION (DB save failure): cleans up newly copied private file, keeps originals & DB paths intact
        RevenueComplaintAttachment::updating(function (RevenueComplaintAttachment $m) use ($attFwd) {
            if ((int) $m->id === (int) $attFwd->id) {
                throw new \RuntimeException('Simulated DB failure during migration');
            }
        });

        try {
            $exitFail = Artisan::call('revenue:migrate-attachments', ['--execute' => true]);
            $this->assertSame(1, $exitFail);
        } finally {
            RevenueComplaintAttachment::flushEventListeners();
        }

        // attInit and attClose succeeded; attFwd failed cleanly without orphan or broken DB path
        $this->assertStringStartsWith(RevenueAttachmentStorage::PRIVATE_ROOT . '/', $attInit->fresh()->file_path);
        $this->assertStringStartsWith(RevenueAttachmentStorage::PRIVATE_ROOT . '/', $attClose->fresh()->file_path);
        $this->assertSame($pubFwdPath, $attFwd->fresh()->file_path);
        $this->assertSame('revenue-matters/complaints/does_not_exist.pdf', $attMissing->fresh()->file_path);
        // Only 2 private files exist (attInit & attClose) — attFwd's newly copied private file was cleaned up!
        $this->assertCount(2, Storage::disk('local')->allFiles());
        // ALL original public files remain untouched!
        Storage::disk('public')->assertExists($pubInitPath);
        Storage::disk('public')->assertExists($pubFwdPath);
        Storage::disk('public')->assertExists($pubClosePath);

        // 3. REPEATABLE RE-RUN (--execute): skips already-migrated records and migrates remaining attFwd cleanly
        $exitSuccess = Artisan::call('revenue:migrate-attachments', ['--execute' => true]);
        $this->assertSame(0, $exitSuccess);

        $attInit->refresh();
        $attFwd->refresh();
        $attClose->refresh();

        $this->assertCount(3, Storage::disk('local')->allFiles());
        $this->assertSame($initBytes, Storage::disk('local')->get($attInit->file_path));
        $this->assertSame($fwdBytes, Storage::disk('local')->get($attFwd->file_path));
        $this->assertSame($closeBytes, Storage::disk('local')->get($attClose->file_path));

        // Originals STILL retained after --execute
        Storage::disk('public')->assertExists($pubInitPath);
        Storage::disk('public')->assertExists($pubFwdPath);
        Storage::disk('public')->assertExists($pubClosePath);

        // Second clean re-run is 100% idempotent (0 duplicates)
        $this->assertSame(0, Artisan::call('revenue:migrate-attachments', ['--execute' => true]));
        $this->assertCount(3, Storage::disk('local')->allFiles());

        // Authenticated download serves migrated private files cleanly
        $this->actingAs($this->officerB)
            ->get(route('revenue-matters.complaints.attachments.show', [$complaint, $attFwd->id]))
            ->assertOk();

        // 4. Separate explicit cleanup: dry-run preview deletes nothing; --confirm deletes ONLY verified exact migrated copies
        $unmigratedPublicFile = 'revenue-matters/complaints/unverified_orphan.pdf';
        Storage::disk('public')->put($unmigratedPublicFile, 'Not migrated anywhere');

        // Unrelated public file with IDENTICAL BYTES (same size & SHA-256) to $attInit must NOT be deleted!
        $unrelatedIdenticalBytesPublicFile = 'revenue-matters/complaints/unrelated_identical_bytes.pdf';
        Storage::disk('public')->put($unrelatedIdenticalBytesPublicFile, $initBytes);

        // Cannot combine --execute and --cleanup-public
        $this->assertSame(1, Artisan::call('revenue:migrate-attachments', ['--execute' => true, '--cleanup-public' => true]));

        // Cleanup dry-run deletes nothing
        $this->assertSame(0, Artisan::call('revenue:migrate-attachments', ['--cleanup-public' => true]));
        Storage::disk('public')->assertExists($pubInitPath);
        Storage::disk('public')->assertExists($pubFwdPath);
        Storage::disk('public')->assertExists($pubClosePath);
        Storage::disk('public')->assertExists($unmigratedPublicFile);
        Storage::disk('public')->assertExists($unrelatedIdenticalBytesPublicFile);

        // Confirmed cleanup deletes ONLY the 3 exact migrated originals; preserves BOTH unverified orphan AND unrelated identical-bytes public file!
        $this->assertSame(0, Artisan::call('revenue:migrate-attachments', ['--cleanup-public' => true, '--confirm' => true]));
        Storage::disk('public')->assertMissing($pubInitPath);
        Storage::disk('public')->assertMissing($pubFwdPath);
        Storage::disk('public')->assertMissing($pubClosePath);
        Storage::disk('public')->assertExists($unmigratedPublicFile);
        Storage::disk('public')->assertExists($unrelatedIdenticalBytesPublicFile);

        // Private copies remain intact and downloadable after public cleanup
        Storage::disk('local')->assertExists($attInit->file_path);
        Storage::disk('local')->assertExists($attFwd->file_path);
        Storage::disk('local')->assertExists($attClose->file_path);
        $this->actingAs($this->officerA)
            ->get(route('revenue-matters.complaints.attachments.show', [$complaint, $attInit->id]))
            ->assertOk();
    }

    public function test_cleanup_rejects_escaped_private_paths(): void
    {
        $complaint = RevenueComplaint::create([
            'citizen_name' => 'Escaped Path Citizen',
            'subject' => 'Private Root Escape Guard',
            'description' => 'Ensure escaped private paths never authorize public deletion.',
            'creator_id' => $this->officerA->id,
            'current_holder_id' => $this->officerA->id,
            'custody_stack' => [$this->officerA->id],
            'status' => RevenueComplaintStatus::OPEN,
        ]);

        $log = RevenueComplaintLog::create([
            'revenue_complaint_id' => $complaint->id,
            'user_id' => $this->officerA->id,
            'action' => 'created',
            'comments' => 'Created.',
        ]);

        // Escaped private DB path (traversal outside revenue-matters/private/) must NEVER authorize public cleanup
        $escapedPublicPath = 'revenue-matters/complaints/escaped_case.pdf';
        $escapedBytes = "%PDF-1.4\nEscaped path content\n%%EOF";
        Storage::disk('public')->put($escapedPublicPath, $escapedBytes);
        Storage::disk('local')->put('outside_private_root.pdf', $escapedBytes);

        RevenueComplaintAttachment::create([
            'revenue_complaint_id' => $complaint->id,
            'revenue_complaint_log_id' => $log->id,
            'user_id' => $this->officerA->id,
            'file_path' => 'revenue-matters/private/../../outside_private_root.pdf',
            'original_name' => 'escaped_case.pdf',
            'file_size' => strlen($escapedBytes),
            'mime_type' => 'application/pdf',
            'attachment_type' => 'initial',
        ]);

        $exit = Artisan::call('revenue:migrate-attachments', ['--cleanup-public' => true, '--confirm' => true]);
        $this->assertSame(0, $exit);

        Storage::disk('public')->assertExists($escapedPublicPath);
    }

    public function test_cleanup_rejects_private_symlink_escaping_private_root(): void
    {
        $complaint = RevenueComplaint::create([
            'citizen_name' => 'Symlink Guard Citizen',
            'subject' => 'Private Symlink Escape Guard',
            'description' => 'Ensure private symlinks pointing outside the private root never authorize public deletion.',
            'creator_id' => $this->officerA->id,
            'current_holder_id' => $this->officerA->id,
            'custody_stack' => [$this->officerA->id],
            'status' => RevenueComplaintStatus::OPEN,
        ]);

        $log = RevenueComplaintLog::create([
            'revenue_complaint_id' => $complaint->id,
            'user_id' => $this->officerA->id,
            'action' => 'created',
            'comments' => 'Created.',
        ]);

        $symlinkPublicPath = 'revenue-matters/complaints/symlink_case.pdf';
        $symlinkBytes = "%PDF-1.4\nSymlink target outside private root\n%%EOF";
        Storage::disk('public')->put($symlinkPublicPath, $symlinkBytes);
        Storage::disk('local')->put('external_symlink_target.pdf', $symlinkBytes);

        $symlinkAtt = RevenueComplaintAttachment::create([
            'revenue_complaint_id' => $complaint->id,
            'revenue_complaint_log_id' => $log->id,
            'user_id' => $this->officerA->id,
            'file_path' => 'placeholder',
            'original_name' => 'symlink_case.pdf',
            'file_size' => strlen($symlinkBytes),
            'mime_type' => 'application/pdf',
            'attachment_type' => 'initial',
        ]);

        $expectedPrivateDest = RevenueAttachmentStorage::PRIVATE_ROOT
            . '/' . $complaint->id
            . '/initial/migrated_' . $symlinkAtt->id . '_' . substr(hash('sha256', $symlinkPublicPath), 0, 12) . '.pdf';
        $symlinkAtt->update(['file_path' => $expectedPrivateDest]);

        $privateDestAbs = Storage::disk('local')->path($expectedPrivateDest);
        $externalTargetAbs = Storage::disk('local')->path('external_symlink_target.pdf');
        @mkdir(dirname($privateDestAbs), 0777, true);
        $symlinkCreated = @symlink($externalTargetAbs, $privateDestAbs);

        if (!$symlinkCreated || !is_link($privateDestAbs)) {
            $this->markTestSkipped('Filesystem symlink creation is not permitted in this Windows environment; symlink-escape cleanup protection could not be exercised.');
        }

        try {
            $this->assertTrue(is_link($privateDestAbs));

            $exit = Artisan::call('revenue:migrate-attachments', ['--cleanup-public' => true, '--confirm' => true]);
            $this->assertSame(0, $exit);

            Storage::disk('public')->assertExists($symlinkPublicPath);
        } finally {
            if (is_link($privateDestAbs)) {
                @unlink($privateDestAbs);
            }
        }
    }
}
