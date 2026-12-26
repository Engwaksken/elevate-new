<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Support\NotificationPreferences;
use App\Services\SignatureRequestService;

class AdminProfileController extends Controller
{
    public function edit(SignatureRequestService $signatures)
    {
        $user = auth()->user();

        return view('admin.profile.edit',[
            'user'=>$user,
            'savedSignature'=>$signatures->savedSignature($user),
        ]);
    }

    /** Save the signature drawn or uploaded on My Profile (a transparent PNG made in the browser). */
    public function signature(Request $request, SignatureRequestService $signatures)
    {
        $data = $request->validate([
            'signature' => ['required', 'string', 'max:1500000'],
            'confirm' => ['accepted'],
        ], [
            'signature.required' => 'Upload or draw your signature first.',
            'confirm.accepted' => 'Confirm that this is your own signature.',
        ]);

        $signatures->storeSavedSignature($request->user(), $data['signature']);

        return redirect()->to(route('admin.profile.edit').'#signature')->with('success', 'Signature saved. It will be placed for you when you sign documents.');
    }

    public function forgetSignature(Request $request, SignatureRequestService $signatures)
    {
        $signatures->forgetSignature($request->user());

        return redirect()->to(route('admin.profile.edit').'#signature')->with('success', 'Your saved signature was removed.');
    }

    public function update(Request $request)
    {
        $user=auth()->user();

        $data=$request->validate([
            'name'=>['required','string','max:190'],
            'email'=>[
                'required','email','max:190',
                Rule::unique('users','email')->ignore($user->id),
            ],
        ]);

        $birthDate=\App\Support\PersonalDetails::birthDate($request);

        $user->update($data);
        \App\Support\PersonalDetails::save($user,$birthDate);

        return back()->with('success','Profile updated.');
    }

    public function notifications(Request $request)
    {
        $data = $request->validate([
            'notifications' => ['nullable', 'array'],
            'notifications.*' => ['string', Rule::in(array_keys(NotificationPreferences::CATEGORIES))],
        ]);

        $categories = array_keys(NotificationPreferences::CATEGORIES);
        $enabled = array_values(array_intersect($categories, $data['notifications'] ?? []));

        $request->user()->forceFill([
            'notification_preferences' => [
                'disabled' => array_values(array_diff($categories, $enabled)),
            ],
        ])->save();

        return back()->with('success', 'Notification preferences updated.');
    }

    public function password(Request $request)
    {
        $user=auth()->user();

        $data=$request->validate([
            'current_password'=>['required','string'],
            'password'=>['required','string',\Illuminate\Validation\Rules\Password::min(8)->mixedCase()->numbers(),'confirmed'],
        ]);

        if(!Hash::check($data['current_password'],$user->password)){
            throw ValidationException::withMessages([
                'current_password'=>'The current password is incorrect.',
            ]);
        }

        $user->update([
            'password'=>Hash::make($data['password']),
        ]);

        app(\App\Services\AccountSessions::class)->endOthers($user, $request->session()->getId());

        return back()->with('success','Password changed. Any other devices were signed out.');
    }
}
