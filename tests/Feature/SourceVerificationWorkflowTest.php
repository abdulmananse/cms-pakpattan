<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Complaint;
use App\Models\ComplaintLog;
use App\Models\ComplaintResolutionAttachment;
use App\Models\ComplaintResolutionSubmission;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Source;
use App\Models\SourceVerificationLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SourceVerificationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected Role $superAdminRole;
    protected Role $adminRole;
    protected Role $departmentRole;
    protected Role $sourceRole;
    protected Role $complainantRole;

    protected User $superAdmin;
    protected User $regularAdmin;
    protected User $deptAUser;
    protected User $deptBUser;
    protected User $supervisorA;
    protected User $supervisorB;
    protected User $supervisorC;
    protected User $citizen;

    protected Department $deptA;
    protected Department $deptB;
    protected Category $category;
    protected Source $sourceVerified;
    protected Source $sourceUnverified;
    protected Source $sourceOtherVerified;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');

        $this->superAdminRole = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $this->adminRole = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $this->departmentRole = Role::firstOrCreate(['name' => 'Department', 'guard_name' => 'web']);
        $this->sourceRole = Role::firstOrCreate(['name' => 'Complaint_Sources', 'guard_name' => 'web']);
        $this->complainantRole = Role::firstOrCreate(['name' => 'Complainant', 'guard_name' => 'web']);

        $allPerms = [
            'Dashboard',
            'Complaints Index',
            'Complaints Show',
            'Complaints Assigned',
            'Complaints Reassigned',
            'Complaints Transfer',
            'Complaints Rejected',
            'Complaints Resolved',
            'Complaints Reopened',
            'Complaints Feedback',
            'Complaints Verify Resolution',
            'Sources Index',
            'Sources Verification Configure',
            'Users Index',
            'Users Update Status',
            'Users Delete',
            'Complaints Download',
        ];

        foreach ($allPerms as $permName) {
            Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
        }

        $this->superAdminRole->syncPermissions($allPerms);
        $this->adminRole->syncPermissions([
            'Dashboard',
            'Complaints Index',
            'Complaints Show',
            'Complaints Assigned',
            'Complaints Reassigned',
            'Complaints Reopened',
            'Complaints Feedback',
            'Sources Index',
            'Complaints Download',
        ]);
        $this->departmentRole->syncPermissions([
            'Dashboard',
            'Complaints Index',
            'Complaints Show',
            'Complaints Resolved',
            'Complaints Transfer',
        ]);
        $this->sourceRole->syncPermissions([
            'Dashboard',
            'Complaints Index',
            'Complaints Show',
            'Complaints Verify Resolution',
            'Complaints Download',
        ]);

        $this->deptA = Department::create(['name' => 'Municipal Committee', 'ordering' => 1, 'is_active' => 1]);
        $this->deptB = Department::create(['name' => 'Public Health', 'ordering' => 2, 'is_active' => 1]);
        $this->category = Category::create(['name' => 'Sanitation', 'code' => 'SAN', 'ordering' => 1, 'is_active' => 1]);

        $this->superAdmin = $this->createUser('Super Admin', 'super_admin_test', $this->superAdminRole);
        $this->regularAdmin = $this->createUser('Regular Admin', 'regular_admin', $this->adminRole);

        $this->deptAUser = $this->createUser('Dept A Officer', 'dept_a_user', $this->departmentRole);
        $this->deptAUser->departments()->sync([$this->deptA->id]);

        $this->deptBUser = $this->createUser('Dept B Officer', 'dept_b_user', $this->departmentRole);
        $this->deptBUser->departments()->sync([$this->deptB->id]);

        $this->supervisorA = $this->createUser('Supervisor A', 'sup_a', $this->sourceRole, 'Focal Person A');
        $this->supervisorB = $this->createUser('Supervisor B', 'sup_b', $this->sourceRole, 'Focal Person B');
        $this->supervisorC = $this->createUser('Supervisor C', 'sup_c', $this->sourceRole, 'Focal Person C');
        $this->citizen = $this->createUser('Citizen One', '3520212345671', $this->complainantRole);

        $this->sourceUnverified = Source::create([
            'name' => 'Walk-in Desk',
            'ordering' => 1,
            'is_active' => 1,
            'requires_verification' => false,
            'primary_supervisor_id' => null,
        ]);

        $this->sourceVerified = Source::create([
            'name' => 'CM Complaint Cell',
            'ordering' => 2,
            'is_active' => 1,
            'requires_verification' => true,
            'primary_supervisor_id' => $this->supervisorA->id,
        ]);

        $this->sourceOtherVerified = Source::create([
            'name' => 'Safe City',
            'ordering' => 3,
            'is_active' => 1,
            'requires_verification' => true,
            'primary_supervisor_id' => $this->supervisorB->id,
        ]);

        $this->supervisorA->update(['source_id' => $this->sourceVerified->id]);
        $this->supervisorB->update(['source_id' => $this->sourceOtherVerified->id]);
    }

    protected function createUser(string $name, string $username, Role $role, ?string $designation = null): User
    {
        $user = User::create([
            'name' => $name,
            'username' => $username,
            'email' => $username . '@example.com',
            'role' => $role->name,
            'designation' => $designation,
            'is_active' => 1,
            'password' => bcrypt('Password@123'),
        ]);
        $user->assignRole($role);
        return $user;
    }

    protected function createComplaint(Source $source, Department $dept, array $overrides = []): Complaint
    {
        static $seq = 100;
        $seq++;

        return Complaint::create(array_merge([
            'complaint_no' => 'SAN-' . $seq,
            'name' => 'Ali Citizen',
            'cnic' => 3520212345671,
            'mobile' => 3001234567,
            'category_id' => $this->category->id,
            'description' => 'Drainage blockage issue on main road.',
            'location' => 'Pakpattan City',
            'department_id' => $dept->id,
            'source_id' => $source->id,
            'complaint_status' => Complaint::STATUS_PENDING,
            'complaint_at' => now(),
            'created_by' => $this->citizen->id,
            'assigned_by' => $this->superAdmin->id,
            'assigned_at' => now(),
        ], $overrides));
    }

    public function test_verification_disabled_source_preserves_direct_resolution_and_reopen_workflow(): void
    {
        $complaint = $this->createComplaint($this->sourceUnverified, $this->deptA);

        $response = $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => 'Direct legacy resolution completed.',
            'attachment' => UploadedFile::fake()->image('legacy_proof.jpg'),
        ]);

        $response->assertRedirect(route('complaints.index'));

        $complaint->refresh();
        $this->assertEquals(Complaint::STATUS_RESOLVED, (int) $complaint->complaint_status);
        $this->assertNull($complaint->verification_status);
        $this->assertEquals('Direct legacy resolution completed.', $complaint->remarks);
        $this->assertNotNull($complaint->resolved_attachment);
        $this->assertCount(0, $complaint->resolutionSubmissions);
        $this->assertDatabaseHas('complaint_logs', [
            'complaint_id' => $complaint->id,
            'type' => 'resolved',
        ]);

        // Reopen and resolve directly again
        $this->actingAs($this->regularAdmin)->post(route('complaints.reopened', $complaint->uuid), [
            'reopen_remarks' => 'Citizen still sees issue.',
        ])->assertRedirect(route('complaints.index'));

        $complaint->refresh();
        $this->assertEquals(Complaint::STATUS_REOPENED, (int) $complaint->complaint_status);

        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => 'Reopened legacy resolution completed.',
            'attachment' => UploadedFile::fake()->image('legacy_reopen_proof.jpg'),
        ])->assertRedirect(route('complaints.index'));

        $complaint->refresh();
        $this->assertEquals(Complaint::STATUS_RESOLVED, (int) $complaint->complaint_status);
        $this->assertEquals('Reopened legacy resolution completed.', $complaint->reopen_resolved_remarks);
        $this->assertCount(0, $complaint->resolutionSubmissions);
        $this->assertDatabaseHas('complaint_logs', [
            'complaint_id' => $complaint->id,
            'type' => 'reopen_resolved',
        ]);
    }

    public function test_verification_enabled_full_lifecycle_with_multiple_returns_resubmissions_and_evidence_preservation(): void
    {
        $complaint = $this->createComplaint($this->sourceVerified, $this->deptA);

        // Cycle 1: Department submits reply + 2 attachments (attempts to tamper complaint_status=1 -> ignored!)
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => 'Cycle 1 reply from department.',
            'complaint_status' => 1,
            'attachment' => UploadedFile::fake()->image('cycle1_photo1.jpg'),
            'attachment_2' => UploadedFile::fake()->create('cycle1_report.pdf', 120, 'application/pdf'),
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $complaint->refresh();
        $this->assertEquals(Complaint::STATUS_AWAITING_VERIFICATION, (int) $complaint->complaint_status);
        $this->assertEquals(Complaint::VERIFICATION_PENDING, $complaint->verification_status);
        $this->assertNull($complaint->resolved_at);
        $this->assertNull($complaint->remarks);
        $this->assertNull($complaint->resolved_attachment);

        // Department cannot submit again while status=5
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => 'Duplicate submission attempt.',
            'attachment' => UploadedFile::fake()->image('dup.jpg'),
        ])->assertSessionHas('error');
        $this->assertCount(1, $complaint->fresh()->resolutionSubmissions);

        // Department cannot approve its own complaint
        $this->actingAs($this->deptAUser)->post(route('complaints.verification.approve', $complaint->uuid), [
            'supervisor_remarks' => 'Trying to self-approve.',
        ])->assertForbidden();

        // Return requires mandatory supervisor remarks
        $this->actingAs($this->supervisorA)->post(route('complaints.verification.return', $complaint->uuid), [
            'supervisor_remarks' => '',
        ])->assertSessionHasErrors('supervisor_remarks');

        // Supervisor A returns Cycle 1
        $this->actingAs($this->supervisorA)->post(route('complaints.verification.return', $complaint->uuid), [
            'supervisor_remarks' => 'Photo is blurry. Please attach clear site clearance photo.',
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $complaint->refresh();
        $this->assertEquals(Complaint::STATUS_PENDING, (int) $complaint->complaint_status);
        $this->assertEquals(Complaint::VERIFICATION_RETURNED, $complaint->verification_status);
        $this->assertEquals(1, $complaint->verification_return_count);

        // Cycle 2: Department resubmits
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => 'Cycle 2 revised reply with clearer image.',
            'attachment' => UploadedFile::fake()->image('cycle2_photo.jpg'),
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $this->assertEquals(Complaint::STATUS_AWAITING_VERIFICATION, (int) $complaint->fresh()->complaint_status);

        // Supervisor A returns Cycle 2 as well (proving unlimited resubmissions)
        $this->actingAs($this->supervisorA)->post(route('complaints.verification.return', $complaint->uuid), [
            'supervisor_remarks' => 'Please also include written completion certificate.',
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $this->assertEquals(2, $complaint->fresh()->verification_return_count);

        // Cycle 3: Department resubmits with certificate + photo
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => 'Cycle 3 final reply with site photo and signed certificate.',
            'attachment' => UploadedFile::fake()->image('cycle3_final.jpg'),
            'attachment_2' => UploadedFile::fake()->create('cycle3_cert.pdf', 80, 'application/pdf'),
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        // Supervisor A approves Cycle 3
        $this->actingAs($this->supervisorA)->post(route('complaints.verification.approve', $complaint->uuid), [
            'supervisor_remarks' => 'Verified on ground. Resolution approved.',
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $complaint->refresh();
        $this->assertEquals(Complaint::STATUS_RESOLVED, (int) $complaint->complaint_status);
        $this->assertEquals(Complaint::VERIFICATION_APPROVED, $complaint->verification_status);
        $this->assertEquals($this->deptAUser->id, (int) $complaint->resolved_by);
        $this->assertEquals($this->supervisorA->id, (int) $complaint->verified_by);
        $this->assertNotNull($complaint->verified_at);
        $this->assertNotNull($complaint->resolved_at);
        $this->assertFalse((bool) $complaint->verified_via_override);
        $this->assertEquals('Cycle 3 final reply with site photo and signed certificate.', $complaint->remarks);
        // Verification attachments remain exclusively on the private (local) disk, never synced to public storage
        $this->assertNull($complaint->resolved_attachment);
        $this->assertNull($complaint->resolved_attachment_2);

        // Verify ALL 3 submission cycles and ALL 5 evidence files are permanently preserved on PRIVATE disk only
        $submissions = $complaint->resolutionSubmissions()->with('attachments')->get();
        $this->assertCount(3, $submissions);
        $this->assertEquals('returned', $submissions[0]->review_status);
        $this->assertEquals('returned', $submissions[1]->review_status);
        $this->assertEquals('approved', $submissions[2]->review_status);

        $allAttachments = ComplaintResolutionAttachment::where('complaint_id', $complaint->id)->get();
        $this->assertCount(5, $allAttachments);
        foreach ($allAttachments as $att) {
            $this->assertStringStartsWith('verification-attachments/' . $complaint->id . '/', $att->file_path);
            Storage::disk('local')->assertExists($att->file_path);
            Storage::disk('public')->assertMissing($att->file_path);
            Storage::disk('public')->assertMissing('complaints/' . basename($att->file_path));
        }

        $logTypes = ComplaintLog::where('complaint_id', $complaint->id)->pluck('type')->all();
        $this->assertContains('verification_submitted', $logTypes);
        $this->assertContains('verification_resubmitted', $logTypes);
        $this->assertContains('verification_returned', $logTypes);
        $this->assertContains('verification_approved', $logTypes);
    }

    public function test_reopened_complaint_on_verification_enabled_source_follows_verification_and_restores_reopened_status_on_return(): void
    {
        $complaint = $this->createComplaint($this->sourceVerified, $this->deptA, [
            'complaint_status' => Complaint::STATUS_RESOLVED,
            'remarks' => 'Original initial resolution remarks.',
            'resolved_attachment' => 'orig_r.jpg',
            'resolved_by' => $this->deptAUser->id,
            'resolved_at' => now()->subDay(),
        ]);

        // Reopen
        $this->actingAs($this->regularAdmin)->post(route('complaints.reopened', $complaint->uuid), [
            'reopen_remarks' => 'Issue recurred after rain.',
        ])->assertRedirect(route('complaints.index'));

        $complaint->refresh();
        $this->assertEquals(Complaint::STATUS_REOPENED, (int) $complaint->complaint_status);

        // Dept submits reopened resolution -> status 5 with pre_verification_status = 3
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => 'Reopened attempt 1 reply.',
            'attachment' => UploadedFile::fake()->image('reopen_attempt1.jpg'),
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $complaint->refresh();
        $this->assertEquals(Complaint::STATUS_AWAITING_VERIFICATION, (int) $complaint->complaint_status);
        $this->assertEquals(Complaint::STATUS_REOPENED, (int) $complaint->pre_verification_status);
        $this->assertNull($complaint->reopen_resolved_remarks);

        // Supervisor returns -> MUST restore status 3 (Reopened), NOT 0!
        $this->actingAs($this->supervisorA)->post(route('complaints.verification.return', $complaint->uuid), [
            'supervisor_remarks' => 'Incomplete reopened repair.',
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $complaint->refresh();
        $this->assertEquals(Complaint::STATUS_REOPENED, (int) $complaint->complaint_status);
        $this->assertEquals(Complaint::VERIFICATION_RETURNED, $complaint->verification_status);

        // Dept resubmits -> Supervisor approves -> syncs to reopen_resolved_* while keeping initial remarks intact
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => 'Reopened attempt 2 complete repair.',
            'attachment' => UploadedFile::fake()->image('reopen_attempt2.jpg'),
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $this->actingAs($this->supervisorA)->post(route('complaints.verification.approve', $complaint->uuid), [
            'supervisor_remarks' => 'Reopened repair verified.',
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $complaint->refresh();
        $this->assertEquals(Complaint::STATUS_RESOLVED, (int) $complaint->complaint_status);
        $this->assertEquals('Original initial resolution remarks.', $complaint->remarks);
        $this->assertEquals('orig_r.jpg', $complaint->resolved_attachment);
        $this->assertEquals('Reopened attempt 2 complete repair.', $complaint->reopen_resolved_remarks);
        $this->assertNull($complaint->reopen_resolved_attachment);
        $approvedAtt = $complaint->latestApprovedSubmission()->attachments->first();
        $this->assertNotNull($approvedAtt);
        Storage::disk('local')->assertExists($approvedAtt->file_path);
        Storage::disk('public')->assertMissing('complaints/' . basename($approvedAtt->file_path));
    }

    public function test_super_admin_emergency_override_requires_remarks_and_is_explicitly_audited(): void
    {
        $complaint = $this->createComplaint($this->sourceVerified, $this->deptA);

        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => 'Department reply awaiting supervisor.',
            'attachment' => UploadedFile::fake()->image('proof.jpg'),
        ]);

        // Super Admin is NOT primary_supervisor_id -> override approve MUST require remarks
        $this->actingAs($this->superAdmin)->post(route('complaints.verification.approve', $complaint->uuid), [
            'supervisor_remarks' => '',
        ])->assertSessionHasErrors('supervisor_remarks');

        // Super Admin emergency override RETURN
        $this->actingAs($this->superAdmin)->post(route('complaints.verification.return', $complaint->uuid), [
            'supervisor_remarks' => 'Supervisor on leave; emergency return for better evidence.',
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $sub1 = $complaint->resolutionSubmissions()->where('submission_no', 1)->first();
        $this->assertTrue((bool) $sub1->is_super_admin_override);
        $this->assertEquals($this->superAdmin->id, (int) $sub1->reviewed_by);
        $this->assertDatabaseHas('complaint_logs', [
            'complaint_id' => $complaint->id,
            'type' => 'override_verify_returned',
        ]);

        // Dept resubmits -> Super Admin emergency override APPROVE
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => 'Updated evidence provided.',
            'attachment' => UploadedFile::fake()->image('proof2.jpg'),
        ]);

        $this->actingAs($this->superAdmin)->post(route('complaints.verification.approve', $complaint->uuid), [
            'supervisor_remarks' => 'Emergency DC office override approval.',
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $complaint->refresh();
        $this->assertEquals(Complaint::STATUS_RESOLVED, (int) $complaint->complaint_status);
        $this->assertTrue((bool) $complaint->verified_via_override);
        $this->assertEquals($this->superAdmin->id, (int) $complaint->verified_by);

        $sub2 = $complaint->resolutionSubmissions()->where('submission_no', 2)->first();
        $this->assertTrue((bool) $sub2->is_super_admin_override);
        $this->assertDatabaseHas('complaint_logs', [
            'complaint_id' => $complaint->id,
            'type' => 'override_verify_approved',
        ]);

        // Audit UI displays explicit Super Admin Override badge
        $this->actingAs($this->superAdmin)->get(route('complaints.show', $complaint->uuid))
            ->assertOk()
            ->assertSee('Super Admin Override');
    }

    public function test_primary_supervisor_reassignment_transfers_pending_cases_without_altering_history(): void
    {
        $complaint = $this->createComplaint($this->sourceVerified, $this->deptA);

        // Cycle 1 submitted & returned by Supervisor A
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => 'Cycle 1 reply.',
            'attachment' => UploadedFile::fake()->image('p1.jpg'),
        ]);
        $this->actingAs($this->supervisorA)->post(route('complaints.verification.return', $complaint->uuid), [
            'supervisor_remarks' => 'Returned by Supervisor A.',
        ]);

        // Cycle 2 submitted while Supervisor A is still primary supervisor
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => 'Cycle 2 reply awaiting review.',
            'attachment' => UploadedFile::fake()->image('p2.jpg'),
        ]);

        // Super Admin reassigns primary supervisor from Supervisor A to Supervisor C
        $this->actingAs($this->superAdmin)->put(route('sources.update', $this->sourceVerified->uuid), [
            'name' => $this->sourceVerified->name,
            'ordering' => $this->sourceVerified->ordering,
            'verification_config_present' => '1',
            'requires_verification' => '1',
            'primary_supervisor_id' => $this->supervisorC->id,
        ])->assertRedirect(route('sources.index'));

        $this->assertDatabaseHas('source_verification_logs', [
            'source_id' => $this->sourceVerified->id,
            'old_supervisor_id' => $this->supervisorA->id,
            'new_supervisor_id' => $this->supervisorC->id,
        ]);

        // Old Supervisor A can no longer approve or return Cycle 2
        $this->actingAs($this->supervisorA)->post(route('complaints.verification.approve', $complaint->uuid), [
            'supervisor_remarks' => 'Old supervisor attempt.',
        ])->assertForbidden();

        // New Supervisor C can view and approve pending Cycle 2
        $this->actingAs($this->supervisorC)->get(route('complaints.show', $complaint->uuid))->assertOk();
        $this->actingAs($this->supervisorC)->post(route('complaints.verification.approve', $complaint->uuid), [
            'supervisor_remarks' => 'Approved by newly assigned Supervisor C.',
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        // Verify Cycle 1 historical reviewer (Supervisor A) is completely unchanged
        $sub1 = $complaint->resolutionSubmissions()->where('submission_no', 1)->first();
        $sub2 = $complaint->resolutionSubmissions()->where('submission_no', 2)->first();

        $this->assertEquals($this->supervisorA->id, (int) $sub1->reviewed_by);
        $this->assertEquals($this->supervisorA->id, (int) $sub2->assigned_supervisor_id);
        $this->assertEquals($this->supervisorC->id, (int) $sub2->reviewed_by);
        $this->assertFalse((bool) $sub2->is_super_admin_override);
    }

    public function test_disabling_verification_keeps_in_flight_cases_in_queue_without_auto_resolving(): void
    {
        $inFlightComplaint = $this->createComplaint($this->sourceVerified, $this->deptA);

        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $inFlightComplaint->uuid), [
            'remarks' => 'Submitted before verification disabled.',
            'attachment' => UploadedFile::fake()->image('inflight.jpg'),
        ]);

        $this->assertEquals(Complaint::STATUS_AWAITING_VERIFICATION, (int) $inFlightComplaint->fresh()->complaint_status);

        // Super Admin disables verification on source (keeping primary_supervisor_id)
        $this->actingAs($this->superAdmin)->put(route('sources.update', $this->sourceVerified->uuid), [
            'name' => $this->sourceVerified->name,
            'ordering' => $this->sourceVerified->ordering,
            'verification_config_present' => '1',
            'requires_verification' => '0',
            'primary_supervisor_id' => $this->supervisorA->id,
        ])->assertRedirect(route('sources.index'))->assertSessionHas('warning');

        // In-flight complaint MUST remain status=5 (NOT auto-resolved)
        $inFlightComplaint->refresh();
        $this->assertEquals(Complaint::STATUS_AWAITING_VERIFICATION, (int) $inFlightComplaint->complaint_status);

        // Designated supervisor can STILL view and approve the in-flight complaint
        $this->actingAs($this->supervisorA)->get(route('complaints.show', $inFlightComplaint->uuid))->assertOk();
        $this->actingAs($this->supervisorA)->post(route('complaints.verification.approve', $inFlightComplaint->uuid), [
            'supervisor_remarks' => 'Finishing in-flight review after toggle-off.',
        ])->assertRedirect(route('complaints.show', $inFlightComplaint->uuid));

        $this->assertEquals(Complaint::STATUS_RESOLVED, (int) $inFlightComplaint->fresh()->complaint_status);

        // A subsequent complaint on the same source (now disabled) resolves directly
        $newComplaint = $this->createComplaint($this->sourceVerified->fresh(), $this->deptA);
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $newComplaint->uuid), [
            'remarks' => 'Direct resolve after disable.',
            'attachment' => UploadedFile::fake()->image('direct_after.jpg'),
        ])->assertRedirect(route('complaints.index'));

        $this->assertEquals(Complaint::STATUS_RESOLVED, (int) $newComplaint->fresh()->complaint_status);
        $this->assertCount(0, $newComplaint->fresh()->resolutionSubmissions);
    }

    public function test_cross_source_supervisor_isolation_and_department_ownership_restrictions(): void
    {
        $complaintSourceA = $this->createComplaint($this->sourceVerified, $this->deptA);
        $complaintSourceB = $this->createComplaint($this->sourceOtherVerified, $this->deptA);

        // Dept B user CANNOT submit resolution for complaint assigned to Dept A
        $this->actingAs($this->deptBUser)->post(route('complaints.resolved', $complaintSourceA->uuid), [
            'remarks' => 'Wrong department attempt.',
            'attachment' => UploadedFile::fake()->image('wrong_dept.jpg'),
        ])->assertForbidden();

        // Dept A submits Source A complaint -> status 5
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaintSourceA->uuid), [
            'remarks' => 'Source A reply.',
            'attachment' => UploadedFile::fake()->image('src_a.jpg'),
        ]);

        // Supervisor B (assigned to Source B) CANNOT view, approve, or return Source A complaint
        $this->actingAs($this->supervisorB)->get(route('complaints.show', $complaintSourceA->uuid))->assertForbidden();
        $this->actingAs($this->supervisorB)->post(route('complaints.verification.approve', $complaintSourceA->uuid), [
            'supervisor_remarks' => 'Cross-source approve attempt.',
        ])->assertForbidden();
        $this->actingAs($this->supervisorB)->post(route('complaints.verification.return', $complaintSourceA->uuid), [
            'supervisor_remarks' => 'Cross-source return attempt.',
        ])->assertForbidden();

        // DataTable query for Supervisor B returns ONLY Source B complaint, never Source A
        $dtResponse = $this->actingAs($this->supervisorB)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post(route('complaints.datatable'));
        $dtResponse->assertOk();
        $returnedNos = collect($dtResponse->json('data'))->pluck('complaint_no')->all();
        $this->assertContains($complaintSourceB->complaint_no, $returnedNos);
        $this->assertNotContains($complaintSourceA->complaint_no, $returnedNos);

        // Regular Admin CANNOT approve/return Source A complaint either
        $this->actingAs($this->regularAdmin)->post(route('complaints.verification.approve', $complaintSourceA->uuid), [
            'supervisor_remarks' => 'Regular admin attempt.',
        ])->assertForbidden();
    }

    public function test_only_super_admin_can_configure_source_verification_and_active_supervisor_cannot_be_deactivated(): void
    {
        // Regular Admin with Sources Index cannot tamper with verification settings
        $this->actingAs($this->regularAdmin)->put(route('sources.update', $this->sourceUnverified->uuid), [
            'name' => $this->sourceUnverified->name,
            'ordering' => $this->sourceUnverified->ordering,
            'verification_config_present' => '1',
            'requires_verification' => '1',
            'primary_supervisor_id' => $this->supervisorB->id,
        ])->assertRedirect(route('sources.index'));

        $this->sourceUnverified->refresh();
        $this->assertFalse((bool) $this->sourceUnverified->requires_verification);
        $this->assertNull($this->sourceUnverified->primary_supervisor_id);

        // Department user cannot access sources update at all (403)
        $this->actingAs($this->deptAUser)->put(route('sources.update', $this->sourceVerified->uuid), [
            'name' => $this->sourceVerified->name,
            'ordering' => 2,
            'verification_config_present' => '1',
            'requires_verification' => '0',
        ])->assertForbidden();
        $this->assertTrue((bool) $this->sourceVerified->fresh()->requires_verification);

        // Enabling verification without a supervisor fails validation
        $this->actingAs($this->superAdmin)->put(route('sources.update', $this->sourceUnverified->uuid), [
            'name' => $this->sourceUnverified->name,
            'ordering' => 1,
            'verification_config_present' => '1',
            'requires_verification' => '1',
            'primary_supervisor_id' => '',
        ])->assertSessionHasErrors('primary_supervisor_id');

        // Active primary supervisor cannot be deactivated or deleted while assigned
        $deactivateResp = $this->actingAs($this->superAdmin)
            ->get(route('users.updateStatus', $this->supervisorA->uuid));
        $deactivateResp->assertJson(['success' => false]);
        $this->assertEquals(1, (int) $this->supervisorA->fresh()->is_active);

        $deleteResp = $this->actingAs($this->superAdmin)
            ->delete(route('users.destroy', $this->supervisorA->uuid));
        $deleteResp->assertJson(['success' => false]);
        $this->assertDatabaseHas('users', ['id' => $this->supervisorA->id]);
    }

    public function test_citizen_facing_views_hide_unapproved_replies_and_attachments_until_final_approval(): void
    {
        $complaint = $this->createComplaint($this->sourceVerified, $this->deptA);

        $secretDeptRemark = 'INTERNAL UNVERIFIED DEPT REPLY 98765';
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => $secretDeptRemark,
            'attachment' => UploadedFile::fake()->image('unverified_evidence.jpg'),
        ]);

        // Public status tracker hides unapproved evidence and reports under verification
        $statusResp = $this->post(route('complaint-status.check'), [
            'complaint_no' => $complaint->complaint_no,
        ]);
        $statusResp->assertOk();
        $this->assertStringContainsString('under supervisor verification', strtolower($statusResp->json('message')));
        $this->assertNull($statusResp->json('after_link'));
        $this->assertNull($statusResp->json('after_image'));

        // Citizen detail view hides unapproved remarks and unapproved evidence
        $this->actingAs($this->citizen)->get(route('complaint.show', $complaint->uuid))
            ->assertOk()
            ->assertDontSee($secretDeptRemark)
            ->assertDontSee('unverified_evidence')
            ->assertSee('under supervisor verification');

        // Citizen cannot submit feedback while awaiting verification
        $this->actingAs($this->citizen)->post(route('complaint-feedback.submit', $complaint->uuid), [
            'feedback_type' => 'Satisfied',
        ])->assertRedirect(route('complaint.show', $complaint->uuid));
        $this->assertNull($complaint->fresh()->feedback_type);

        // Once Supervisor A approves:
        // - Unauthenticated guest status check sees "successfully resolved" but NO private evidence URL
        // - Authenticated citizen sees resolved status AND authenticated private evidence route
        $this->actingAs($this->supervisorA)->post(route('complaints.verification.approve', $complaint->uuid), [
            'supervisor_remarks' => 'Approved.',
        ]);

        auth()->logout();
        $guestStatusAfter = $this->post(route('complaint-status.check'), [
            'complaint_no' => $complaint->complaint_no,
        ]);
        $guestStatusAfter->assertOk();
        $this->assertStringContainsString('successfully resolved', strtolower($guestStatusAfter->json('message')));
        $this->assertNull($guestStatusAfter->json('after_link'));

        $citizenStatusAfter = $this->actingAs($this->citizen)->post(route('complaint-status.check'), [
            'complaint_no' => $complaint->complaint_no,
        ]);
        $citizenStatusAfter->assertOk();
        $this->assertStringContainsString('successfully resolved', strtolower($citizenStatusAfter->json('message')));
        $this->assertStringContainsString('/verification-attachments/', (string) $citizenStatusAfter->json('after_link'));

        $this->actingAs($this->citizen)->get(route('complaint.show', $complaint->uuid))
            ->assertOk()
            ->assertSee($secretDeptRemark)
            ->assertSee('/verification-attachments/');
    }

    public function test_private_verification_attachment_download_authorization_and_security_controls(): void
    {
        $complaintA = $this->createComplaint($this->sourceVerified, $this->deptA);
        $complaintB = $this->createComplaint($this->sourceOtherVerified, $this->deptB);
        $otherCitizen = $this->createUser('Other Citizen', '3520299999999', $this->complainantRole);

        // Cycle 1: Submitted (Pending) -> later Returned
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaintA->uuid), [
            'remarks' => 'Cycle 1 unapproved submission.',
            'attachment' => UploadedFile::fake()->image('cycle1_pending.jpg'),
            'attachment_2' => UploadedFile::fake()->create('cycle1_doc.pdf', 100, 'application/pdf'),
        ]);

        $cycle1Submission = $complaintA->resolutionSubmissions()->with('attachments')->where('submission_no', 1)->first();
        $cycle1Img = $cycle1Submission->attachments->firstWhere('slot', 1);
        $cycle1Pdf = $cycle1Submission->attachments->firstWhere('slot', 2);

        // Stored strictly on private (local) disk, NEVER on public disk
        Storage::disk('local')->assertExists($cycle1Img->file_path);
        Storage::disk('local')->assertExists($cycle1Pdf->file_path);
        Storage::disk('public')->assertMissing($cycle1Img->file_path);
        Storage::disk('public')->assertMissing('complaints/' . basename($cycle1Img->file_path));

        // 1. Unauthenticated guest cannot download -> redirected to login
        auth()->logout();
        $this->get(route('complaints.verification.attachments.show', [$complaintA->uuid, $cycle1Img->id]))
            ->assertRedirect(route('login'));

        // 2. Citizen CANNOT download pending submission attachment (403)
        $this->actingAs($this->citizen)
            ->get(route('complaints.verification.attachments.show', [$complaintA->uuid, $cycle1Img->id]))
            ->assertForbidden();

        // 3. Cross-source Supervisor B CANNOT download Source A attachment (403)
        $this->actingAs($this->supervisorB)
            ->get(route('complaints.verification.attachments.show', [$complaintA->uuid, $cycle1Img->id]))
            ->assertForbidden();

        // 4. Unrelated Department B officer CANNOT download Dept A attachment (403)
        $this->actingAs($this->deptBUser)
            ->get(route('complaints.verification.attachments.show', [$complaintA->uuid, $cycle1Img->id]))
            ->assertForbidden();

        // 5. Authorized Supervisor A, Dept A officer, and Super Admin CAN download pending attachment (200)
        $supResp = $this->actingAs($this->supervisorA)
            ->get(route('complaints.verification.attachments.show', [$complaintA->uuid, $cycle1Img->id, 'inline' => 1]));
        $supResp->assertOk();
        $supResp->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', (string) $supResp->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $supResp->headers->get('Cache-Control'));

        // PDF MUST force attachment disposition even when ?inline=1 is requested (XSS/script protection)
        $pdfResp = $this->actingAs($this->supervisorA)
            ->get(route('complaints.verification.attachments.show', [$complaintA->uuid, $cycle1Pdf->id, 'inline' => 1]));
        $pdfResp->assertOk();
        $this->assertStringContainsString('attachment', (string) $pdfResp->headers->get('Content-Disposition'));

        $this->actingAs($this->deptAUser)
            ->get(route('complaints.verification.attachments.show', [$complaintA->uuid, $cycle1Img->id]))
            ->assertOk();

        $this->actingAs($this->superAdmin)
            ->get(route('complaints.verification.attachments.show', [$complaintA->uuid, $cycle1Img->id]))
            ->assertOk();

        // Supervisor A returns Cycle 1 -> Dept A submits Cycle 2 -> Supervisor A approves Cycle 2
        $this->actingAs($this->supervisorA)->post(route('complaints.verification.return', $complaintA->uuid), [
            'supervisor_remarks' => 'Need clearer photo.',
        ]);

        // Citizen still CANNOT download returned Cycle 1 attachment
        $this->actingAs($this->citizen)
            ->get(route('complaints.verification.attachments.show', [$complaintA->uuid, $cycle1Img->id]))
            ->assertForbidden();

        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaintA->uuid), [
            'remarks' => 'Cycle 2 approved submission.',
            'attachment' => UploadedFile::fake()->image('cycle2_approved.jpg'),
        ]);

        $this->actingAs($this->supervisorA)->post(route('complaints.verification.approve', $complaintA->uuid), [
            'supervisor_remarks' => 'Approved Cycle 2.',
        ]);

        $cycle2Submission = $complaintA->resolutionSubmissions()->with('attachments')->where('submission_no', 2)->first();
        $cycle2Img = $cycle2Submission->attachments->first();

        // 6. After final approval: Citizen CAN download APPROVED Cycle 2 attachment, but STILL CANNOT download RETURNED Cycle 1 attachment!
        $this->actingAs($this->citizen)
            ->get(route('complaints.verification.attachments.show', [$complaintA->uuid, $cycle2Img->id]))
            ->assertOk();
        $this->actingAs($this->citizen)
            ->get(route('complaints.verification.attachments.show', [$complaintA->uuid, $cycle1Img->id]))
            ->assertForbidden();

        // 7. Another citizen CANNOT download Citizen One's approved attachment (403)
        $this->actingAs($otherCitizen)
            ->get(route('complaints.verification.attachments.show', [$complaintA->uuid, $cycle2Img->id]))
            ->assertForbidden();

        // 8. Authorized staff (Supervisor A, Dept A, Super Admin) retain access to BOTH historical returned Cycle 1 AND approved Cycle 2
        $this->actingAs($this->supervisorA)
            ->get(route('complaints.verification.attachments.show', [$complaintA->uuid, $cycle1Img->id]))
            ->assertOk();
        $this->actingAs($this->deptAUser)
            ->get(route('complaints.verification.attachments.show', [$complaintA->uuid, $cycle1Img->id]))
            ->assertOk();

        // 9. IDOR protection: requesting Complaint A's attachment via Complaint B's UUID returns 404
        $this->actingAs($this->superAdmin)
            ->get(route('complaints.verification.attachments.show', [$complaintB->uuid, $cycle2Img->id]))
            ->assertNotFound();

        // 10. Path traversal protection: tampered path containing '..' returns 404
        $cycle2Img->update(['file_path' => 'verification-attachments/../.env']);
        $this->actingAs($this->superAdmin)
            ->get(route('complaints.verification.attachments.show', [$complaintA->uuid, $cycle2Img->id]))
            ->assertNotFound();
    }

    public function test_supervisor_cannot_access_other_source_via_reports_exports_dashboard_actions_or_front_show(): void
    {
        $this->sourceRole->givePermissionTo([
            Permission::firstOrCreate(['name' => 'Pending Complaints', 'guard_name' => 'web']),
            Permission::firstOrCreate(['name' => 'Resolved Complaints', 'guard_name' => 'web']),
            Permission::firstOrCreate(['name' => 'Summary', 'guard_name' => 'web']),
            Permission::firstOrCreate(['name' => 'Source Complaint Charts', 'guard_name' => 'web']),
            Permission::firstOrCreate(['name' => 'Department Complaint Charts', 'guard_name' => 'web']),
            Permission::firstOrCreate(['name' => 'Complaints Reopened', 'guard_name' => 'web']),
            Permission::firstOrCreate(['name' => 'Complaints Assigned', 'guard_name' => 'web']),
            Permission::firstOrCreate(['name' => 'Complaints Rejected', 'guard_name' => 'web']),
        ]);

        $complaintSourceA = $this->createComplaint($this->sourceVerified, $this->deptA, [
            'complaint_no' => 'SAN-LEAK-A',
            'complaint_status' => Complaint::STATUS_PENDING,
        ]);
        $complaintSourceAResolved = $this->createComplaint($this->sourceVerified, $this->deptA, [
            'complaint_no' => 'SAN-LEAK-A-RES',
            'complaint_status' => Complaint::STATUS_RESOLVED,
        ]);
        $complaintSourceB = $this->createComplaint($this->sourceOtherVerified, $this->deptA, [
            'complaint_no' => 'SAN-OWN-B',
            'complaint_status' => Complaint::STATUS_PENDING,
        ]);

        // 1. Direct citizen route /complaint/{uuid} blocked for cross-source supervisor
        $this->actingAs($this->supervisorB)
            ->get(route('complaint.show', $complaintSourceA->uuid))
            ->assertForbidden();

        // 2. Cross-source action endpoints blocked
        $this->actingAs($this->supervisorB)
            ->post(route('complaints.assigned', $complaintSourceA->uuid), ['department_id' => $this->deptB->id])
            ->assertForbidden();
        $this->actingAs($this->supervisorB)
            ->get(route('complaints.rejected', $complaintSourceA->uuid))
            ->assertForbidden();
        $this->actingAs($this->supervisorB)
            ->post(route('complaints.reopened', $complaintSourceAResolved->uuid), ['reopen_remarks' => 'Unauthorized reopen'])
            ->assertForbidden();

        // 3. Reports (pending, resolved, summary) only include Supervisor B's own source, never Source A
        $this->actingAs($this->supervisorB)
            ->get(route('reports.pendingComplaints'))
            ->assertOk()
            ->assertSee($this->sourceOtherVerified->name)
            ->assertDontSee($this->sourceVerified->name);

        $this->actingAs($this->supervisorB)
            ->get(route('reports.resolvedComplaints'))
            ->assertOk()
            ->assertDontSee($this->sourceVerified->name);

        $this->actingAs($this->supervisorB)
            ->get(route('reports.summary'))
            ->assertOk()
            ->assertSee($this->sourceOtherVerified->name)
            ->assertDontSee($this->sourceVerified->name);

        // 4. CSV export includes only Supervisor B's complaint, never Source A's complaints
        $exportResp = $this->actingAs($this->supervisorB)->post(route('reports.download.export'), [
            'columns' => ['complaint_no', 'complaint_status'],
        ]);
        $exportResp->assertOk();
        $csvContent = $exportResp->streamedContent();
        $this->assertStringContainsString('SAN-OWN-B', $csvContent);
        $this->assertStringNotContainsString('SAN-LEAK-A', $csvContent);
        $this->assertStringNotContainsString('SAN-LEAK-A-RES', $csvContent);

        // 5. Dashboard source charts only list Supervisor B's source
        $this->actingAs($this->supervisorB)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee($this->sourceOtherVerified->name)
            ->assertDontSee($this->sourceVerified->name);
    }

    public function test_failed_database_insert_during_verification_submission_cleans_up_private_files(): void
    {
        $complaint = $this->createComplaint($this->sourceVerified, $this->deptA);

        $insertAttempt = 0;
        ComplaintResolutionAttachment::creating(function () use (&$insertAttempt) {
            $insertAttempt++;
            // Allow first attachment row insert, then fail on the second attachment row insert
            // after both files have already been stored on the private disk.
            if ($insertAttempt === 2) {
                throw new \RuntimeException('Simulated attachment DB insert failure');
            }
        });

        try {
            $response = $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
                'remarks' => 'Submission whose second attachment DB insert will fail.',
                'attachment' => UploadedFile::fake()->image('evidence_one.jpg'),
                'attachment_2' => UploadedFile::fake()->create('evidence_two.pdf', 100, 'application/pdf'),
            ]);

            $response->assertStatus(500);
        } finally {
            ComplaintResolutionAttachment::flushEventListeners();
        }

        // Zero orphaned files remain on the private disk (both first and second stored files deleted)
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame([], Storage::disk('public')->allFiles());

        // Transaction rolled back completely
        $this->assertSame(0, ComplaintResolutionSubmission::where('complaint_id', $complaint->id)->count());
        $this->assertSame(0, ComplaintResolutionAttachment::where('complaint_id', $complaint->id)->count());
        $this->assertEquals(Complaint::STATUS_PENDING, (int) $complaint->fresh()->complaint_status);
    }

    public function test_historical_approved_evidence_remains_accessible_to_citizen_across_reopen_and_resubmission(): void
    {
        $complaint = $this->createComplaint($this->sourceVerified, $this->deptA);

        // Cycle 1: Submit and Approve
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => 'Cycle 1 approved resolution.',
            'attachment' => UploadedFile::fake()->image('cycle1_approved.jpg'),
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $this->actingAs($this->supervisorA)->post(route('complaints.verification.approve', $complaint->uuid), [
            'supervisor_remarks' => 'Cycle 1 looks good.',
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $cycle1Att = ComplaintResolutionSubmission::where('complaint_id', $complaint->id)
            ->where('submission_no', 1)
            ->firstOrFail()
            ->attachments()
            ->firstOrFail();

        // Cycle 1 approved: citizen can access Cycle 1 evidence and see it on citizen detail page
        $this->actingAs($this->citizen)
            ->get(route('complaints.verification.attachments.show', [$complaint->uuid, $cycle1Att->id]))
            ->assertOk();
        $this->actingAs($this->citizen)
            ->get(route('complaint.show', $complaint->uuid))
            ->assertOk()
            ->assertSee($cycle1Att->downloadUrl($complaint), false);

        // Reopen complaint -> Cycle 2 submitted (Pending)
        $this->actingAs($this->regularAdmin)->post(route('complaints.reopened', $complaint->uuid), [
            'reopen_remarks' => 'Issue recurred, please re-check.',
        ])->assertRedirect(route('complaints.index'));

        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => 'Cycle 2 pending revision.',
            'attachment' => UploadedFile::fake()->image('cycle2_pending.jpg'),
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $cycle2Att = ComplaintResolutionSubmission::where('complaint_id', $complaint->id)
            ->where('submission_no', 2)
            ->firstOrFail()
            ->attachments()
            ->firstOrFail();

        // While Cycle 2 is pending: Cycle 1 remains accessible (200) & visible; Cycle 2 is denied (403) & hidden
        $this->actingAs($this->citizen)
            ->get(route('complaints.verification.attachments.show', [$complaint->uuid, $cycle1Att->id]))
            ->assertOk();
        $this->actingAs($this->citizen)
            ->get(route('complaints.verification.attachments.show', [$complaint->uuid, $cycle2Att->id]))
            ->assertForbidden();
        $this->actingAs($this->citizen)
            ->get(route('complaint.show', $complaint->uuid))
            ->assertOk()
            ->assertSee($cycle1Att->downloadUrl($complaint), false)
            ->assertDontSee($cycle2Att->downloadUrl($complaint), false);

        // Supervisor returns Cycle 2 -> Cycle 1 STILL accessible, returned Cycle 2 STILL permanently denied
        $this->actingAs($this->supervisorA)->post(route('complaints.verification.return', $complaint->uuid), [
            'supervisor_remarks' => 'Attach clearer Cycle 2 proof.',
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $this->actingAs($this->citizen)
            ->get(route('complaints.verification.attachments.show', [$complaint->uuid, $cycle1Att->id]))
            ->assertOk();
        $this->actingAs($this->citizen)
            ->get(route('complaints.verification.attachments.show', [$complaint->uuid, $cycle2Att->id]))
            ->assertForbidden();

        // Cycle 3 submitted and approved -> BOTH Cycle 1 and Cycle 3 accessible & shown; returned Cycle 2 remains denied
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => 'Cycle 3 final approved resolution.',
            'attachment' => UploadedFile::fake()->image('cycle3_approved.jpg'),
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $this->actingAs($this->supervisorA)->post(route('complaints.verification.approve', $complaint->uuid), [
            'supervisor_remarks' => 'Cycle 3 verified and approved.',
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $cycle3Att = ComplaintResolutionSubmission::where('complaint_id', $complaint->id)
            ->where('submission_no', 3)
            ->firstOrFail()
            ->attachments()
            ->firstOrFail();

        $this->actingAs($this->citizen)
            ->get(route('complaints.verification.attachments.show', [$complaint->uuid, $cycle1Att->id]))
            ->assertOk();
        $this->actingAs($this->citizen)
            ->get(route('complaints.verification.attachments.show', [$complaint->uuid, $cycle3Att->id]))
            ->assertOk();
        $this->actingAs($this->citizen)
            ->get(route('complaints.verification.attachments.show', [$complaint->uuid, $cycle2Att->id]))
            ->assertForbidden();

        $this->actingAs($this->citizen)
            ->get(route('complaint.show', $complaint->uuid))
            ->assertOk()
            ->assertSee($cycle1Att->downloadUrl($complaint), false)
            ->assertSee($cycle3Att->downloadUrl($complaint), false)
            ->assertDontSee($cycle2Att->downloadUrl($complaint), false);
    }

    public function test_multi_role_complainant_and_department_or_supervisor_access_and_ordinary_complainant_isolation(): void
    {
        // Multi-role user: Complainant + Department (Dept A)
        $multiDeptUser = $this->createUser('Dual Dept Complainant', 'dual_dept_user', $this->departmentRole);
        $multiDeptUser->assignRole($this->complainantRole);
        $multiDeptUser->departments()->sync([$this->deptA->id]);

        // Multi-role user: Complainant + Complaint_Sources (assigned as primary supervisor of sourceVerified)
        $multiSupUser = $this->createUser('Dual Supervisor Complainant', 'dual_sup_user', $this->sourceRole);
        $multiSupUser->assignRole($this->complainantRole);
        $multiSupUser->update(['source_id' => $this->sourceVerified->id]);
        $this->sourceVerified->update(['primary_supervisor_id' => $multiSupUser->id]);

        $otherCitizen = $this->createUser('Ordinary Citizen Two', '3520288888888', $this->complainantRole);

        // Complaint 1: Created by Citizen One, assigned to Dept A, on sourceVerified
        $complaintDeptA = $this->createComplaint($this->sourceVerified, $this->deptA, [
            'created_by' => $this->citizen->id,
        ]);
        // Complaint 2: Created by multiDeptUser themselves, assigned to Dept B (NOT their department!), on sourceOtherVerified
        $ownComplaintInDeptB = $this->createComplaint($this->sourceOtherVerified, $this->deptB, [
            'created_by' => $multiDeptUser->id,
        ]);
        // Complaint 3: Created by Citizen One, assigned to Dept B, on sourceOtherVerified
        $complaintDeptBOtherSource = $this->createComplaint($this->sourceOtherVerified, $this->deptB, [
            'created_by' => $this->citizen->id,
        ]);

        // Submit pending verification on Complaint 1 (by deptAUser) and Complaint 2 (by deptBUser)
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaintDeptA->uuid), [
            'remarks' => 'Pending Dept A submission.',
            'attachment' => UploadedFile::fake()->image('dept_a_pending.jpg'),
        ])->assertRedirect(route('complaints.show', $complaintDeptA->uuid));

        $deptAPendingAtt = ComplaintResolutionSubmission::where('complaint_id', $complaintDeptA->id)
            ->firstOrFail()->attachments()->firstOrFail();

        $this->actingAs($this->deptBUser)->post(route('complaints.resolved', $ownComplaintInDeptB->uuid), [
            'remarks' => 'Pending Dept B submission on multiDeptUser own complaint.',
            'attachment' => UploadedFile::fake()->image('dept_b_pending.jpg'),
        ])->assertRedirect(route('complaints.show', $ownComplaintInDeptB->uuid));

        $deptBPendingAtt = ComplaintResolutionSubmission::where('complaint_id', $ownComplaintInDeptB->id)
            ->firstOrFail()->attachments()->firstOrFail();

        // 1. Multi-role Complainant + Dept A user CAN view and download Dept A complaint created by someone else
        $this->actingAs($multiDeptUser)
            ->get(route('complaints.show', $complaintDeptA->uuid))
            ->assertOk();
        $this->actingAs($multiDeptUser)
            ->get(route('complaints.verification.attachments.show', [$complaintDeptA->uuid, $deptAPendingAtt->id]))
            ->assertOk();

        // 2. Multi-role Complainant + Dept A user CANNOT view unrelated Dept B complaint created by another citizen
        $this->actingAs($multiDeptUser)
            ->get(route('complaints.show', $complaintDeptBOtherSource->uuid))
            ->assertForbidden();

        // 3. Multi-role Complainant + Dept A user CAN view their OWN complaint assigned to Dept B,
        //    but CANNOT download its unapproved pending attachment (since they lack internal access to Dept B)
        $this->actingAs($multiDeptUser)
            ->get(route('complaint.show', $ownComplaintInDeptB->uuid))
            ->assertOk();
        $this->actingAs($multiDeptUser)
            ->get(route('complaints.verification.attachments.show', [$ownComplaintInDeptB->uuid, $deptBPendingAtt->id]))
            ->assertForbidden();

        // Once Supervisor B approves ownComplaintInDeptB, multiDeptUser CAN download its approved attachment as complainant
        $this->actingAs($this->supervisorB)->post(route('complaints.verification.approve', $ownComplaintInDeptB->uuid), [
            'supervisor_remarks' => 'Approved.',
        ])->assertRedirect(route('complaints.show', $ownComplaintInDeptB->uuid));

        $this->actingAs($multiDeptUser)
            ->get(route('complaints.verification.attachments.show', [$ownComplaintInDeptB->uuid, $deptBPendingAtt->id]))
            ->assertOk();

        // 4. Multi-role Complainant + Source Supervisor CAN view & download pending attachment on their supervised source
        $this->actingAs($multiSupUser)
            ->get(route('complaints.show', $complaintDeptA->uuid))
            ->assertOk();
        $this->actingAs($multiSupUser)
            ->get(route('complaints.verification.attachments.show', [$complaintDeptA->uuid, $deptAPendingAtt->id]))
            ->assertOk();

        //    ...and still CANNOT view another source's complaint
        $this->actingAs($multiSupUser)
            ->get(route('complaints.show', $complaintDeptBOtherSource->uuid))
            ->assertForbidden();

        // 5. Ordinary Complainant still CANNOT view another citizen's complaint or download its attachments
        $this->actingAs($otherCitizen)
            ->get(route('complaint.show', $complaintDeptA->uuid))
            ->assertForbidden();
        $this->actingAs($otherCitizen)
            ->get(route('complaints.verification.attachments.show', [$complaintDeptA->uuid, $deptAPendingAtt->id]))
            ->assertForbidden();
    }

    public function test_unicode_urdu_filename_download_safe_image_rendering_and_check_status_precedence(): void
    {
        // Start with a complaint that already has an older legacy resolved_attachment, then gets reopened
        $complaint = $this->createComplaint($this->sourceVerified, $this->deptA, [
            'complaint_status' => Complaint::STATUS_REOPENED,
            'resolved_attachment' => 'legacy_before_reopen.jpg',
        ]);

        // Submit an Urdu-named PDF and an Urdu-named JPEG image
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => 'Urdu evidence submission.',
            'attachment' => UploadedFile::fake()->create('رپورٹ ثبوت.pdf', 120, 'application/pdf'),
            'attachment_2' => UploadedFile::fake()->image('تصویر ثبوت.jpg'),
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $submission = ComplaintResolutionSubmission::where('complaint_id', $complaint->id)
            ->with('attachments')
            ->firstOrFail();
        $urduPdf = $submission->attachments->firstWhere('slot', 1);
        $urduImg = $submission->attachments->firstWhere('slot', 2);

        // 1. Staff view (complaints.show + verification-review-card): renders <img> ONLY for safe image, NOT for PDF
        $staffHtml = $this->actingAs($this->supervisorA)
            ->get(route('complaints.show', $complaint->uuid))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('<img src="' . $urduImg->downloadUrl($complaint, true) . '"', $staffHtml);
        $this->assertStringNotContainsString('<img src="' . $urduPdf->downloadUrl($complaint, true) . '"', $staffHtml);

        // 2. Download Urdu PDF with ?inline=1 -> MUST force attachment disposition with RFC 5987 filename* and ASCII fallback
        $pdfResp = $this->actingAs($this->supervisorA)
            ->get(route('complaints.verification.attachments.show', [$complaint->uuid, $urduPdf->id, 'inline' => 1]));
        $pdfResp->assertOk();
        $pdfDisposition = (string) $pdfResp->headers->get('Content-Disposition');
        $this->assertStringStartsWith('attachment;', $pdfDisposition);
        $this->assertStringContainsString("filename*=utf-8''", strtolower($pdfDisposition));
        $this->assertStringContainsString('.pdf', $pdfDisposition);

        // 3. Download Urdu JPEG with ?inline=1 -> inline disposition with RFC 5987 filename*
        $imgResp = $this->actingAs($this->supervisorA)
            ->get(route('complaints.verification.attachments.show', [$complaint->uuid, $urduImg->id, 'inline' => 1]));
        $imgResp->assertOk();
        $imgDisposition = (string) $imgResp->headers->get('Content-Disposition');
        $this->assertStringStartsWith('inline;', $imgDisposition);
        $this->assertStringContainsString("filename*=utf-8''", strtolower($imgDisposition));

        // 4. Approve the submission
        $this->actingAs($this->supervisorA)->post(route('complaints.verification.approve', $complaint->uuid), [
            'supervisor_remarks' => 'Verified Urdu evidence.',
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        // 5. Citizen view (front-complaints.show): renders <img> ONLY for safe image, NOT for PDF
        $citizenHtml = $this->actingAs($this->citizen)
            ->get(route('complaint.show', $complaint->uuid))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('<img src="' . $urduImg->downloadUrl($complaint, true) . '"', $citizenHtml);
        $this->assertStringNotContainsString('<img src="' . $urduPdf->downloadUrl($complaint, true) . '"', $citizenHtml);

        // 6. checkStatus() precedence: prefers approved verification submission over older legacy resolved_attachment
        $citizenStatus = $this->actingAs($this->citizen)->post(route('complaint-status.check'), [
            'complaint_no' => $complaint->complaint_no,
        ]);
        $citizenStatus->assertOk();
        $this->assertStringContainsString('/verification-attachments/', (string) $citizenStatus->json('after_link'));
        $this->assertStringNotContainsString('legacy_before_reopen.jpg', (string) $citizenStatus->json('after_link'));

        // Unauthenticated guest must NOT fall back to older legacy attachment when resolved via verification workflow
        auth()->logout();
        $guestStatus = $this->post(route('complaint-status.check'), [
            'complaint_no' => $complaint->complaint_no,
        ]);
        $guestStatus->assertOk();
        $this->assertNull($guestStatus->json('after_link'));
        $this->assertNull($guestStatus->json('after_image'));

        // Even if an approved verification submission has zero attachments, checkStatus() must NOT fall back
        // to an older legacy resolved_attachment
        $submission->attachments()->delete();
        $citizenAfterNoAtt = $this->actingAs($this->citizen)->post(route('complaint-status.check'), [
            'complaint_no' => $complaint->complaint_no,
        ]);
        $citizenAfterNoAtt->assertOk();
        $this->assertNull($citizenAfterNoAtt->json('after_link'));
        $this->assertNull($citizenAfterNoAtt->json('after_image'));
    }

    public function test_complaint_ownership_cannot_bypass_internal_staff_access_or_transfer_restrictions(): void
    {
        // Multi-role user 1: Complainant + Department (Dept A)
        $complainantDeptA = $this->createUser('Complainant Dept A', 'comp_dept_a', $this->departmentRole);
        $complainantDeptA->assignRole($this->complainantRole);
        $complainantDeptA->departments()->sync([$this->deptA->id]);

        // Multi-role user 2: Complainant + Complaint_Sources (assigned to sourceVerified)
        $complainantSourceA = $this->createUser('Complainant Source A', 'comp_source_a', $this->sourceRole);
        $complainantSourceA->assignRole($this->complainantRole);
        $complainantSourceA->update(['source_id' => $this->sourceVerified->id]);
        $this->sourceVerified->update(['primary_supervisor_id' => $complainantSourceA->id]);

        // Multi-role user 3: Department (Dept A) + Complaint_Sources (sourceVerified)
        $deptAAndSourceA = $this->createUser('Dept A And Source A', 'dept_a_src_a', $this->departmentRole);
        $deptAAndSourceA->assignRole($this->sourceRole);
        $deptAAndSourceA->departments()->sync([$this->deptA->id]);
        $deptAAndSourceA->update(['source_id' => $this->sourceVerified->id]);

        // Complaint 1: Lodged by complainantDeptA, but assigned to Dept B (NOT their department) on sourceOtherVerified
        $ownComplaintInDeptB = $this->createComplaint($this->sourceOtherVerified, $this->deptB, [
            'created_by' => $complainantDeptA->id,
            'complaint_status' => Complaint::STATUS_PENDING,
        ]);

        // Complaint 2: Lodged by complainantSourceA, on sourceOtherVerified (NOT their source), assigned to Dept B
        $ownComplaintInOtherSource = $this->createComplaint($this->sourceOtherVerified, $this->deptB, [
            'created_by' => $complainantSourceA->id,
            'complaint_status' => Complaint::STATUS_PENDING,
        ]);

        // Complaint 3: On sourceVerified, assigned to Dept B (for testing Dept A + Source A transfer guard)
        $sourceAComplaintInDeptB = $this->createComplaint($this->sourceVerified, $this->deptB, [
            'created_by' => $this->citizen->id,
            'complaint_status' => Complaint::STATUS_PENDING,
        ]);

        // Complaint 4: Assigned to Dept A (legitimate department access & transfer)
        $deptAComplaint = $this->createComplaint($this->sourceVerified, $this->deptA, [
            'created_by' => $this->citizen->id,
            'complaint_status' => Complaint::STATUS_PENDING,
        ]);

        // 1. Complainant + Dept A CANNOT access internal staff page OR transfer their own complaint assigned to Dept B
        $this->actingAs($complainantDeptA)
            ->get(route('complaints.show', $ownComplaintInDeptB->uuid))
            ->assertForbidden();

        $this->actingAs($complainantDeptA)
            ->post(route('complaints.transfer', $ownComplaintInDeptB->uuid), [
                'transfer_department_id' => $this->deptA->id,
            ])
            ->assertForbidden();
        $this->assertEquals($this->deptB->id, (int) $ownComplaintInDeptB->fresh()->department_id);

        // Submit pending Dept B reply with secret internal remark & evidence -> then return it
        $secretRemark = 'CONFIDENTIAL DEPT B UNAPPROVED REPLY 54321';
        $this->actingAs($this->deptBUser)->post(route('complaints.resolved', $ownComplaintInDeptB->uuid), [
            'remarks' => $secretRemark,
            'attachment' => UploadedFile::fake()->image('dept_b_secret.jpg'),
        ])->assertRedirect(route('complaints.show', $ownComplaintInDeptB->uuid));

        $pendingAtt = ComplaintResolutionSubmission::where('complaint_id', $ownComplaintInDeptB->id)
            ->firstOrFail()->attachments()->firstOrFail();

        // Still blocked on internal staff page (cannot leak unapproved remarks), denied pending attachment download,
        // yet CAN still view their own complaint on citizen-facing page without seeing unapproved remarks/evidence
        $this->actingAs($complainantDeptA)
            ->get(route('complaints.show', $ownComplaintInDeptB->uuid))
            ->assertForbidden();
        $this->actingAs($complainantDeptA)
            ->get(route('complaints.verification.attachments.show', [$ownComplaintInDeptB->uuid, $pendingAtt->id]))
            ->assertForbidden();
        $this->actingAs($complainantDeptA)
            ->get(route('complaint.show', $ownComplaintInDeptB->uuid))
            ->assertOk()
            ->assertDontSee($secretRemark)
            ->assertDontSee('dept_b_secret');

        // After supervisor returns submission, returned evidence remains inaccessible on both internal and citizen routes
        $this->actingAs($this->supervisorB)->post(route('complaints.verification.return', $ownComplaintInDeptB->uuid), [
            'supervisor_remarks' => 'Internal supervisor return instruction.',
        ])->assertRedirect(route('complaints.show', $ownComplaintInDeptB->uuid));

        $this->actingAs($complainantDeptA)
            ->get(route('complaints.show', $ownComplaintInDeptB->uuid))
            ->assertForbidden();
        $this->actingAs($complainantDeptA)
            ->get(route('complaints.verification.attachments.show', [$ownComplaintInDeptB->uuid, $pendingAtt->id]))
            ->assertForbidden();
        $this->actingAs($complainantDeptA)
            ->get(route('complaint.show', $ownComplaintInDeptB->uuid))
            ->assertOk()
            ->assertDontSee($secretRemark)
            ->assertDontSee('Internal supervisor return instruction.');

        // 2. Complainant + Complaint_Sources A CANNOT access internal staff page for their own complaint on another source,
        //    but CAN view it via citizen-facing page AND can still access their own source's complaints internally
        $this->actingAs($complainantSourceA)
            ->get(route('complaints.show', $ownComplaintInOtherSource->uuid))
            ->assertForbidden();
        $this->actingAs($complainantSourceA)
            ->get(route('complaint.show', $ownComplaintInOtherSource->uuid))
            ->assertOk();
        $this->actingAs($complainantSourceA)
            ->get(route('complaints.show', $deptAComplaint->uuid))
            ->assertOk();

        // 3. Normal Department user who also holds Complaint_Sources for Source A CANNOT transfer a Source A complaint
        //    that is currently assigned to Dept B (not their own department)
        $this->actingAs($deptAAndSourceA)
            ->get(route('complaints.show', $sourceAComplaintInDeptB->uuid))
            ->assertOk();
        $this->actingAs($deptAAndSourceA)
            ->post(route('complaints.transfer', $sourceAComplaintInDeptB->uuid), [
                'transfer_department_id' => $this->deptA->id,
            ])
            ->assertForbidden();
        $this->assertEquals($this->deptB->id, (int) $sourceAComplaintInDeptB->fresh()->department_id);

        // 4. Existing legitimate Department, source supervisor, and unrestricted Admin/Super Admin access continues to work
        $this->actingAs($this->deptAUser)
            ->get(route('complaints.show', $deptAComplaint->uuid))
            ->assertOk();
        $this->actingAs($this->deptAUser)
            ->post(route('complaints.transfer', $deptAComplaint->uuid), [
                'transfer_department_id' => $this->deptB->id,
            ])
            ->assertRedirect(route('complaints.index'));
        $this->assertEquals($this->deptB->id, (int) $deptAComplaint->fresh()->department_id);

        // Unrestricted Super Admin can still view and transfer across departments
        $this->actingAs($this->superAdmin)
            ->get(route('complaints.show', $sourceAComplaintInDeptB->uuid))
            ->assertOk();
        $this->actingAs($this->superAdmin)
            ->post(route('complaints.transfer', $sourceAComplaintInDeptB->uuid), [
                'transfer_department_id' => $this->deptA->id,
            ])
            ->assertRedirect(route('complaints.index'));
        $this->assertEquals($this->deptA->id, (int) $sourceAComplaintInDeptB->fresh()->department_id);
    }

    public function test_cannot_clear_primary_supervisor_while_pending_verification_cases_exist_even_when_disabling_verification(): void
    {
        $complaint = $this->createComplaint($this->sourceVerified, $this->deptA);

        // Submit complaint so sourceVerified now has a pending verification case (status = 5)
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $complaint->uuid), [
            'remarks' => 'Pending reply while supervisor config is edited.',
            'attachment' => UploadedFile::fake()->image('pending_cfg.jpg'),
        ])->assertRedirect(route('complaints.show', $complaint->uuid));

        $this->assertEquals(Complaint::STATUS_AWAITING_VERIFICATION, (int) $complaint->fresh()->complaint_status);
        $initialLogCount = SourceVerificationLog::where('source_id', $this->sourceVerified->id)->count();

        // 1. Disabling verification while clearing primary_supervisor_id MUST be rejected
        $this->actingAs($this->superAdmin)->put(route('sources.update', $this->sourceVerified->uuid), [
            'name' => $this->sourceVerified->name,
            'ordering' => $this->sourceVerified->ordering,
            'verification_config_present' => '1',
            'requires_verification' => '0',
            'primary_supervisor_id' => '',
        ])->assertSessionHasErrors('primary_supervisor_id');

        $this->sourceVerified->refresh();
        $this->assertTrue((bool) $this->sourceVerified->requires_verification);
        $this->assertEquals($this->supervisorA->id, (int) $this->sourceVerified->primary_supervisor_id);
        $this->assertEquals($initialLogCount, SourceVerificationLog::where('source_id', $this->sourceVerified->id)->count());

        // 2. Keeping verification enabled while clearing primary_supervisor_id MUST also be rejected
        $this->actingAs($this->superAdmin)->put(route('sources.update', $this->sourceVerified->uuid), [
            'name' => $this->sourceVerified->name,
            'ordering' => $this->sourceVerified->ordering,
            'verification_config_present' => '1',
            'requires_verification' => '1',
            'primary_supervisor_id' => '',
        ])->assertSessionHasErrors('primary_supervisor_id');

        // 3. Disabling verification while replacing primary supervisor with another active eligible supervisor SUCCEEDS
        $this->actingAs($this->superAdmin)->put(route('sources.update', $this->sourceVerified->uuid), [
            'name' => $this->sourceVerified->name,
            'ordering' => $this->sourceVerified->ordering,
            'verification_config_present' => '1',
            'requires_verification' => '0',
            'primary_supervisor_id' => $this->supervisorC->id,
        ])->assertRedirect(route('sources.index'))->assertSessionHas('warning');

        $this->sourceVerified->refresh();
        $this->assertFalse((bool) $this->sourceVerified->requires_verification);
        $this->assertEquals($this->supervisorC->id, (int) $this->sourceVerified->primary_supervisor_id);

        // Historical submission record retains original assigned_supervisor_id (Supervisor A)
        $submission = $complaint->resolutionSubmissions()->where('submission_no', 1)->firstOrFail();
        $this->assertEquals($this->supervisorA->id, (int) $submission->assigned_supervisor_id);

        // Old supervisor A can no longer review; new supervisor C CAN review & approve the pending case
        $this->actingAs($this->supervisorA)
            ->post(route('complaints.verification.approve', $complaint->uuid), [
                'supervisor_remarks' => 'Old supervisor attempt.',
            ])
            ->assertForbidden();

        $this->actingAs($this->supervisorC)
            ->get(route('complaints.show', $complaint->uuid))
            ->assertOk();
        $this->actingAs($this->supervisorC)
            ->post(route('complaints.verification.approve', $complaint->uuid), [
                'supervisor_remarks' => 'Approved by replacement supervisor while verification disabled.',
            ])
            ->assertRedirect(route('complaints.show', $complaint->uuid));

        $this->assertEquals(Complaint::STATUS_RESOLVED, (int) $complaint->fresh()->complaint_status);
        $this->assertEquals($this->supervisorC->id, (int) $submission->fresh()->reviewed_by);
        $this->assertEquals($this->supervisorA->id, (int) $submission->fresh()->assigned_supervisor_id);

        // 4. Once NO pending verification cases remain, clearing primary_supervisor_id with verification disabled succeeds
        $this->actingAs($this->superAdmin)->put(route('sources.update', $this->sourceVerified->uuid), [
            'name' => $this->sourceVerified->name,
            'ordering' => $this->sourceVerified->ordering,
            'verification_config_present' => '1',
            'requires_verification' => '0',
            'primary_supervisor_id' => '',
        ])->assertRedirect(route('sources.index'));

        $this->assertNull($this->sourceVerified->fresh()->primary_supervisor_id);
    }

    public function test_super_admin_cannot_approve_own_submission_but_can_override_approve_others_submissions(): void
    {
        // Grant Super Admin department membership on Dept A so they can legitimately submit a resolution
        $this->superAdmin->departments()->sync([$this->deptA->id]);

        $ownSubmittedComplaint = $this->createComplaint($this->sourceVerified, $this->deptA);
        $otherSubmittedComplaint = $this->createComplaint($this->sourceVerified, $this->deptA);

        // 1. Super Admin submits a resolution on ownSubmittedComplaint
        $this->actingAs($this->superAdmin)->post(route('complaints.resolved', $ownSubmittedComplaint->uuid), [
            'remarks' => 'Resolution submitted by Super Admin acting for Dept A.',
            'attachment' => UploadedFile::fake()->image('sa_submitted.jpg'),
        ])->assertRedirect(route('complaints.show', $ownSubmittedComplaint->uuid));

        $ownSubmittedComplaint->refresh();
        $this->assertEquals(Complaint::STATUS_AWAITING_VERIFICATION, (int) $ownSubmittedComplaint->complaint_status);

        // Super Admin MUST NOT be able to approve or return their own submission (even via Super Admin override)
        $this->actingAs($this->superAdmin)->post(route('complaints.verification.approve', $ownSubmittedComplaint->uuid), [
            'supervisor_remarks' => 'Attempting self-approval as Super Admin.',
        ])->assertForbidden();

        $this->actingAs($this->superAdmin)->post(route('complaints.verification.return', $ownSubmittedComplaint->uuid), [
            'supervisor_remarks' => 'Attempting self-return as Super Admin.',
        ])->assertForbidden();

        $this->assertEquals(Complaint::STATUS_AWAITING_VERIFICATION, (int) $ownSubmittedComplaint->fresh()->complaint_status);

        // Designated source supervisor (a different user) CAN still approve Super Admin's submission
        $this->actingAs($this->supervisorA)->post(route('complaints.verification.approve', $ownSubmittedComplaint->uuid), [
            'supervisor_remarks' => 'Independently verified by source supervisor.',
        ])->assertRedirect(route('complaints.show', $ownSubmittedComplaint->uuid));

        $this->assertEquals(Complaint::STATUS_RESOLVED, (int) $ownSubmittedComplaint->fresh()->complaint_status);

        // 2. Another user (Dept A officer) submits a resolution on otherSubmittedComplaint
        $this->actingAs($this->deptAUser)->post(route('complaints.resolved', $otherSubmittedComplaint->uuid), [
            'remarks' => 'Resolution submitted by Dept A officer.',
            'attachment' => UploadedFile::fake()->image('dept_submitted.jpg'),
        ])->assertRedirect(route('complaints.show', $otherSubmittedComplaint->uuid));

        // Super Admin override still requires mandatory remarks
        $this->actingAs($this->superAdmin)->post(route('complaints.verification.approve', $otherSubmittedComplaint->uuid), [
            'supervisor_remarks' => '',
        ])->assertSessionHasErrors('supervisor_remarks');

        // Super Admin CAN emergency-override approve another user's submission with mandatory remarks and full audit trail
        $this->actingAs($this->superAdmin)->post(route('complaints.verification.approve', $otherSubmittedComplaint->uuid), [
            'supervisor_remarks' => 'Emergency override approval for Dept A officer submission.',
        ])->assertRedirect(route('complaints.show', $otherSubmittedComplaint->uuid));

        $otherSubmittedComplaint->refresh();
        $this->assertEquals(Complaint::STATUS_RESOLVED, (int) $otherSubmittedComplaint->complaint_status);
        $this->assertTrue((bool) $otherSubmittedComplaint->verified_via_override);
        $this->assertEquals($this->superAdmin->id, (int) $otherSubmittedComplaint->verified_by);

        $overrideSub = $otherSubmittedComplaint->resolutionSubmissions()->where('submission_no', 1)->firstOrFail();
        $this->assertTrue((bool) $overrideSub->is_super_admin_override);
        $this->assertEquals($this->superAdmin->id, (int) $overrideSub->reviewed_by);
        $this->assertDatabaseHas('complaint_logs', [
            'complaint_id' => $otherSubmittedComplaint->id,
            'type' => 'override_verify_approved',
            'submission_id' => $overrideSub->id,
        ]);
    }
}
