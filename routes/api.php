<?php

use Illuminate\Http\Request;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\FeedbackController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:api')->get('/user', function (Request $request) {
    return $request->user();
});

//Route::get('/laboratories', [ApiController::class, 'laboratoryList']);
Route::apiResource('laboratories', 'ApiController');
Route::post('icd10/search/{keyword}', 'TelemedicineApiCtrl@searchIcd10');
Route::post('check/labresult',[ApiController::class, 'checkLabResult']);
// Route::post('patient/followup', 'TelemedicineApiCtrl@patientFollowUp');
//api for telemedicine app
Route::post('telemed/login', 'TelemedicineApiCtrl@login');
Route::get('telemed/test', 'TelemedicineApiCtrl@test');
Route::get('telemed/appointment/calendar', 'TelemedicineApiCtrl@appointmentCalendar');
Route::get('telemed/appointment/getAppointment/{id}', 'TelemedicineApiCtrl@getAppointmentDetails');
Route::post('addPatient/store', 'TelemedicineApiCtrl@storePatient');
Route::post('doctor/refer/{type}', 'TelemedicineApiCtrl@referPatient');
Route::get('reasons_for_referral', 'TelemedicineApiCtrl@getReasonForReferral');
Route::get('tracker/activities/{facility_id}', 'TelemedicineApiCtrl@getTrackerDetailsTest');
Route::post('register/patient', 'TelemedicineApiCtrl@registerPatient');
Route::get('LabRequest', 'ApiController@index');
Route::post('/mobile/video/prescriptions/version2', 'ApiController@savePrescription_version2');
Route::get('checkIfUserIsPatient/{patient_id}', 'TelemedicineApiCtrl@checkIfUserIsPatient');
Route::get('checkIfUserIsPatient/tracking/{tracking_id}', 'TelemedicineApiCtrl@checkIfUserIsPatientTracking');
Route::get('schedule/check-slots', 'TelemedicineApiCtrl@checkAvailableSlots');
Route::get('/video/normal/newform/{id}', 'TelemedicineApiCtrl@normalFormTelemedApi');
Route::get('/public/video/form-data/{id}', 'doctor\NewFormCtrl@publicTelemedFormData');
Route::get('/reco/activity/{code}', 'TelemedicineApiCtrl@getRecoActivity');
Route::get('/tracking/{code}/{user_id}', 'FeedbackCtrl@GetTrackingApi');
// get this endpoint for the reco messages in new referral13
Route::get('/reco/attachments','FeedbackController@fileindex');
Route::get('/reco/attachments/all', 'FeedbackController@fileindexAll');
// Route::get('/reco/attachment/{id}/{index}','FeedbackController@filedownload');

Route::middleware('signed')->group(function () {
    Route::get('/reco/{code}/messages', [FeedbackController::class, 'guestVueFeedback'])
        ->name('api.reco.messages');

    Route::post('/reco/{code}/{sender_id}/message', [FeedbackController::class, 'guestSaveFeedback'])
        ->name('api.reco.message.send');
});
Route::post('submit/recommendation/{code}', 'TelemedicineApiCtrl@saveMedCert');
Route::middleware('appointment.email.token')->group(function () {
    Route::get('/internal/appointment-email-candidates', 'AppointmentCheckApi@checkAppointment');
    Route::patch(
        'internal/appointments/{activity_id}/email-status',
        'AppointmentCheckApi@updateEmailStatus'
    );
});