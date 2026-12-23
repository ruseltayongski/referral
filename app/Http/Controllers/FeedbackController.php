<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Feedback;
use App\User;
use App\Events\SocketReco;
use Illuminate\Support\Facades\DB; 
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class FeedbackController extends Controller
{
    private function getfeedbackData($code)
    {
        return Feedback::select(
            'feedback.id as id',
            'feedback.sender as sender',
            'feedback.message',
            'feedback.filename',
            'feedback.guest_name',
            'users.fname as fname',
            'users.lname as lname',
            'facility.name as facility',
            'facility.abbr as abbr',
            'feedback.created_at as date',
            'feedback.code'
        )
            ->leftJoin('users', 'users.id', '=', 'feedback.sender')
            ->leftJoin('facility', 'facility.id', '=', 'users.facility_id')
            ->where('code', $code)
            ->orderBy('id', 'asc')
            ->get()
            ->map(function ($row) {
                if ((int) $row->sender === 0) {
                    // Guest — no user_id to resolve, use what they typed at send time
                    $row->sender_name   = $row->guest_name ?: 'Patient';
                    $row->facility_name = 'Patient';
                } else {
                    // Real user — resolved via the sender (user_id) join above
                    $row->sender_name = trim(
                        ucwords(mb_strtolower($row->fname)) . ' ' . ucwords(mb_strtolower($row->lname))
                    ) ?: 'Unknown';
                    $row->facility_name = $row->facility ?: 'Patient';
                }
                return $row;
            });
    }

    private function authorizeApi(Request $request)
    {
        $key = $request->header('X-API-KEY');

        return $key &&
            hash_equals(config('services.referral_api.key'), $key);
    }

    // Get feedback attachment records
    public function fileindex(Request $request)
    {
        if (!$this->authorizeApi($request)) {
            return response()->json([
                'message' => 'Unauthorized'
            ], 401);
        }

        $code = $request->query('code');

        if (empty($code)) {
            return response()->json([
                'message' => 'Feedback code is required'
            ], 400);
        }

        $feedback = DB::table('feedback')
            ->whereIn('code', $code)
            ->whereNotNull('filename')
            ->where('filename', '<>', '')
            ->orderBy('id', 'asc')
            ->get();

        return response()->json([
            'code' => $code,
            'total' => $feedback->count(),
            'data' => $feedback
        ]);
    }

    public function fileindexAll(Request $request)
    {
        if (!$this->authorizeApi($request)) {
            return response()->json([
                'message' => 'Unauthorized'
            ], 401);
        }

        $feedback = DB::table('feedback')
            ->whereNotNull('filename')
            ->where('filename', '<>', '')
            ->orderBy('id', 'asc')
            ->get();

        return response()->json([
            'total' => $feedback->count(),
            'data' => $feedback
        ]);
    }

    // Download one attachment
    // public function filedownload(Request $request, $id, $index)
    // {
    //     if (!$this->authorizeApi($request)) {
    //         return response()->json([
    //             'message' => 'Unauthorized'
    //         ], 401);
    //     }

    //     $feedback = DB::table('feedback')
    //         ->where('id', $id)
    //         ->first();

    //     if (!$feedback || empty($feedback->filename)) {
    //         return response()->json([
    //             'message' => 'Feedback attachment not found'
    //         ], 404);
    //     }

    //     // Separate multiple attachments
    //     $files = array_values(array_filter(
    //         array_map('trim', explode('|', $feedback->filename))
    //     ));

    //     if (!isset($files[$index])) {
    //         return response()->json([
    //             'message' => 'Attachment index not found'
    //         ], 404);
    //     }

    //     $path = $files[$index];

    //     // Normalize attachment path
    //     $path = ltrim($path, '/');

    //     // Remove public/storage/ or storage/
    //     if (strpos($path, 'public/storage/') === 0) {
    //         $path = substr($path, strlen('public/storage/'));
    //     } elseif (strpos($path, 'storage/') === 0) {
    //         $path = substr($path, strlen('storage/'));
    //     }

    //     // Allow only RecoChat attachment files
    //     if (
    //         strpos($path, 'RecoChat/') !== 0 ||
    //         strpos($path, '..') !== false ||
    //         strpos($path, '\\') !== false
    //     ) {
    //         return response()->json([
    //             'message' => 'Invalid attachment path',
    //             'path' => $path
    //         ], 400);
    //     }

    //     $disk = Storage::disk('public');

    //     if (!$disk->exists($path)) {
    //         return response()->json([
    //             'message' => 'Physical attachment file not found',
    //             'path' => $path
    //         ], 404);
    //     }

    //     return response()->download(
    //         $disk->path($path),
    //         basename($path)
    //     );
    // }

    public function guestVueFeedback(Request $request, $code)
    {
        $data = $this->getfeedbackData($code);

        return response()->json([
            'messages' => $data,
            'code' => $code,
        ]);
    }

    public function guestSaveFeedback(Request $request, $code, $sender_id)
    {
        // Log::info('guestSaveFeedback request: ' . $request);
        // Log::info('sender_id: ' . $sender_id);
        $displayName = trim($request->input('display_name', 'Patient')) ?: 'Patient';
        $username_ = User::select('username')->where('id', $sender_id)->first();
        $files = $request->file('file_upload');
        $file_paths = [];


        if ($files && is_array($files)) {
            foreach ($files as $file) {
                if ($file->isValid()) {
                    $extension = $file->getClientOriginalExtension();
                    $uniqueName = 'guest_' . Str::random(10) . '_' . time() . '.' . $extension;
                    $path = $file->storeAs('RecoChat/' . $username_->username, $uniqueName, 'public');
                    $file_paths[] = '/public' . Storage::url($path);
                }
            }
        }
    
        $files_pathname = implode('|', $file_paths);

        $feedback = Feedback::create([
            'code'       => $code,
            'sender'     => $sender_id,
            'receiver'   => 0,
            'guest_name' => $displayName,
            'filename'   => $files_pathname,
            'message'    => $request->input('message'),
        ]);

        // ParamCtrl::feedbackContent likely resolves name/facility by user id lookup —
        // it needs a guest-aware overload/param since sender=0 has no user row.
        $reco_json = ParamCtrl::feedbackContent(
            $code,
            $sender_id,
            $request->input('message'),
            $files_pathname,
            $displayName // <-- add this param to feedbackContent's signature
        );

        broadcast(new SocketReco($reco_json));

        return response()->json([
            'success'  => true,
            'id'       => $feedback->id,
            'filename' => $files_pathname,
        ]);
    }
}
