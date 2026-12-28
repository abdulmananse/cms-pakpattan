<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\CategoryRequest;
use App\Http\Requests\ComplaintRequest;
use App\Models\Category;
use App\Models\Complaint;
use App\Models\User;
use App\Policies\ComplaintPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Hash;

class FrontComplaintController extends Controller
{
    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $categories = Category::active()->orderBy('ordering')->pluck('name', 'id');
        return view('front-complaints.create', get_defined_vars());
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \App\Http\Request\ComplaintRequest  $request
     * @return \Illuminate\Http\Response
     */
    public function store(ComplaintRequest $request)
    {
        // dd($request->all());
        $userId = NULL;
        if (Auth::check()) {
            $user = Auth::user();
            $userId = $user->id;
            $name = $user->name;
            $username = $user->username;
            $mobile = $user->mobile;
        } else {
            $name = $request->name;
            $username = $request->username;
            $password = generatePassword();
            $mobile = $request->mobile;

            $user = User::create([
                'name' => $request->name,
                'username' => $username,
                'mobile' => $mobile,
                'role' => 'Complainant',
                'email' => @$request->email,
                'address' => $request->address,
                'password' => Hash::make($password),
            ]);

            if($user) {
                $user->assignRole('Complainant');
                $userId = $user->id;
            }
        }

        $category = Category::find($request->category);

        $complaintData = $request->validated();

        $lastId = Complaint::max('id') + 1;
        $complaintNo = $category->code .'-'. str_pad($lastId, 3, '0', STR_PAD_LEFT);
        $complaintData['complaint_no'] = $complaintNo;
        $complaintData['name'] = $name;
        $complaintData['cnic'] = $username;
        $complaintData['mobile'] = $mobile;
        $complaintData['category_id'] = $category->id;
        $complaintData['created_by'] = $userId;
        $complaintData['source_id'] = 1;
        $complaintData['complaint_at'] = date('Y-m-d H:i:s');

        if ($request->hasFile('attachment')) {
            $extension = $request->file('attachment')->getClientOriginalExtension();
            $fileName = $complaintNo . '.' . $extension;
            $request->file('attachment')->storeAs('complaints', $fileName, 'public');
            $complaintData['attachment'] = $fileName;
        }

        $complaint = Complaint::create($complaintData);

        if (Auth::check()) {
            $message = "Your complaint has been registered successfully. Your complaint number is: <b>" . $complaintNo . "</b>";
        } else {
            $message = "Your complaint has been registered successfully. Your account has also been created. <br/> Your complaint number is: <b>" . $complaintNo . "</b> <br/> Your username is: <b>" . $username . "</b> <br/> Your password is: <b>" . $password . "</b> <br/> Please change your password after login.";
        }

        if ($complaint) {
            complaintLog($complaint, 'creation');
        }
        
        Session::flash('success', $message);
        return redirect()->route('complaint');
    }

    public function checkStatus (Request $request) {
        
        $request->validate([
            'complaint_no' => 'required'
        ]);

        $complaintNo = $request->complaint_no;

        $complaint = Complaint::where('complaint_no', $request->complaint_no)->first();

        $beforeLink = $beforeImage = $afterLink = $afterImage = NULL;
        if($complaint) {
            if ($complaint->complaint_status == 5) {
                $message = 'Respected Citizen, your complaint resolution is currently under supervisor verification.';
            } elseif ($complaint->complaint_status == 0 && $complaint->approved_by == NULL) {
                $message = 'Respected Citizen, your complaint is in process and will be resolved very soon.';
            } elseif ($complaint->complaint_status == 0 && $complaint->approved_by != NULL && $complaint->assigned_by == NULL) {
                $message = 'Your complaint has been approved by the admin.';
            } elseif ($complaint->complaint_status == 0 && $complaint->approved_by != NULL && $complaint->department_id != NULL) {
                $message = 'Your complaint has been assigned to the concerned department.';
            } elseif ($complaint->complaint_status == 1) {
                $message = 'Your complaint has been successfully resolved.';
            } elseif ($complaint->complaint_status == 2) {
                $message = 'Your complaint is rejected.';
            } else {
                $message = 'Your complaint is under process.';
            }

            $videoExt = ['mp4', 'mov', 'avi', 'mkv', 'webm'];
            if($complaint->complaint_status == 1) {
                if($complaint->attachment) {
                    $ext = strtolower(pathinfo($complaint->attachment, PATHINFO_EXTENSION));
                    $beforeLink = $beforeImage = asset('storage/complaints/' . $complaint->attachment);
                    if($ext === 'pdf') {
                        $beforeImage = asset('images/pdf_icon.png');
                    } elseif(in_array($ext, $videoExt)) {
                        $beforeImage = asset('images/vlc_icon.png');
                    }                                            
                }
                $approvedSubmission = $complaint->latestApprovedSubmission();

                if ($approvedSubmission) {
                    $approvedAttachment = $approvedSubmission->attachments->first();
                    if (
                        $approvedAttachment
                        && Auth::check()
                        && ComplaintPolicy::canDownloadVerificationAttachment(Auth::user(), $complaint, $approvedAttachment)
                    ) {
                        $ext = strtolower(pathinfo($approvedAttachment->file_path, PATHINFO_EXTENSION));
                        $afterLink = $approvedAttachment->downloadUrl($complaint);
                        if ($ext === 'pdf') {
                            $afterImage = asset('images/pdf_icon.png');
                        } elseif (in_array($ext, ['doc', 'docx'])) {
                            $afterImage = asset('images/doc_icon.jpg');
                        } elseif (in_array($ext, ['ppt', 'pptx'])) {
                            $afterImage = asset('images/pptx_icon.png');
                        } elseif (in_array($ext, $videoExt)) {
                            $afterImage = asset('images/vlc_icon.png');
                        } elseif ($approvedAttachment->isSafeImage()) {
                            $afterImage = $approvedAttachment->downloadUrl($complaint, true);
                        } else {
                            $afterImage = asset('images/doc_icon.jpg');
                        }
                    }
                } elseif ($complaint->resolved_attachment) {
                    $ext = strtolower(pathinfo($complaint->resolved_attachment, PATHINFO_EXTENSION));
                    $afterLink = $afterImage = asset('storage/complaints/' . $complaint->resolved_attachment);
                    if($ext === 'pdf') {
                        $afterImage = asset('images/pdf_icon.png');
                    } elseif(in_array($ext, $videoExt)) {
                        $afterImage = asset('images/vlc_icon.png');
                    }                                            
                }
            }
        } else {
            $message = 'Complaint not found against this complaint no. (' . $complaintNo . ')';
        }

        DB::table('search_logs')->insert([
            'complaint_no' => $complaintNo,
            'response' => $message,
            'user_id' => @Auth::id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => $message,
            'before_link' => $beforeLink,
            'before_image' => $beforeImage,
            'after_link' => $afterLink,
            'after_image' => $afterImage
        ]);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Complaint $complaint
     * @return \Illuminate\Http\Response
     */
    public function show(Complaint $complaint)
    {
        Gate::authorize('view', $complaint);

        // Expose attachments from ALL approved submissions (never pending or returned)
        // so historical approved evidence remains visible across reopen/resubmission cycles.
        $approvedVerificationAttachments = $complaint->approvedSubmissions()
            ->reorder('submission_no', 'asc')
            ->with('attachments')
            ->get()
            ->flatMap(fn ($submission) => $submission->attachments);

        return view('front-complaints.show', get_defined_vars());
    }

    public function submitFeedback(Request $request, Complaint $complaint) {
        if ((int) $complaint->complaint_status !== Complaint::STATUS_RESOLVED) {
            Session::flash('error', 'Feedback can only be submitted once your complaint is officially resolved.');
            return redirect()->route('complaint.show', $complaint->uuid);
        }

        $request->validate([
            'feedback_type' => 'required|string',
            'feedback' => 'nullable|required_if:feedback_type,Not Satisfied,Other|string|max:500',
        ]);

        $complaint->feedback_type = $request->feedback_type;
        $complaint->feedback = ($request->feedback_type === 'Not Satisfied' || $request->feedback_type === 'Other') ? $request->feedback : null;
        $complaint->feedback_at = now();
        $complaint->save();

        complaintLog($complaint, 'feedback');

        Session::flash('success', 'Complaint feedback submitted successfully!');
        return redirect()->route('dashboard');
    }
}
