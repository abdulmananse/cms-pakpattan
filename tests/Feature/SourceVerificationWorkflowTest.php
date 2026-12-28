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
        $this->assertNotNull($complaint->resolved_attachment);
        $this->assertNotNull($complaint->resolved_attachment_2);

        // Verify ALL 3 submission cycles and ALL 5 evidence files are permanently preserved
        $submissions = $complaint->resolutionSubmissions()->with('attachments')->get();
        $this->assertCount(3, $submissions);
        $this->assertEquals('returned', $submissions[0]->review_status);
        $this->assertEquals('returned', $submissions[1]->review_status);
        $this->assertEquals('approved', $submissions[2]->review_status);

        $allAttachments = ComplaintResolutionAttachment::where('complaint_id', $complaint->id)->get();
        $this->assertCount(5, $allAttachments);
        foreach ($allAttachments as $att) {
            Storage::disk('public')->assertExists('complaints/' . $att->file_path);
            $this->assertLessThanOrEqual(30, strlen($att->file_path));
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
        $this->assertNotNull($complaint->reopen_resolved_attachment);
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

        // Once Supervisor A approves, citizen sees resolved status and final evidence
        $this->actingAs($this->supervisorA)->post(route('complaints.verification.approve', $complaint->uuid), [
            'supervisor_remarks' => 'Approved.',
        ]);

        $statusAfter = $this->post(route('complaint-status.check'), [
            'complaint_no' => $complaint->complaint_no,
        ]);
        $statusAfter->assertOk();
        $this->assertStringContainsString('successfully resolved', strtolower($statusAfter->json('message')));
        $this->assertNotNull($statusAfter->json('after_link'));

        $this->actingAs($this->citizen)->get(route('complaint.show', $complaint->uuid))
            ->assertOk()
            ->assertSee($secretDeptRemark);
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
}
