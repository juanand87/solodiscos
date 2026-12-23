<?php

namespace App\Http\Controllers;

use App\Notifications\AccountPasswordReset;
use App\Services\PortalMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Hash,Notification,Password};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountPasswordController extends Controller
{
    private function settings(Request $request): array
    {
        return match ($request->route('account')) {
            'customer' => ['broker'=>'customer_accounts','prefix'=>'customer.password','login'=>'games.covers','label'=>'cuenta personal','minimum'=>8],
            'admin' => ['broker'=>'users','prefix'=>'admin.password','login'=>'login','label'=>'cuenta de administración','minimum'=>12],
        };
    }

    public function form(Request $request)
    {
        $settings = $this->settings($request);
        $token = $request->route('token');
        return response()->view('account-password',['settings'=>$settings,'token'=>$token,'email'=>$request->query('email')])
            ->header('Cache-Control','private, no-store')
            ->header('Referrer-Policy','no-referrer')
            ->header('X-Robots-Tag','noindex, nofollow');
    }

    public function send(Request $request, PortalMail $mail)
    {
        $settings = $this->settings($request);
        $request->merge(['email'=>strtolower(trim((string)$request->input('email')))]);
        $data = $request->validate(['email'=>'required|email|max:254']);
        if (!$mail->ready()) return back()->withErrors(['email'=>'El envío de correos no está disponible por el momento.']);

        try {
            Password::broker($settings['broker'])->sendResetLink($data,function ($account,$token) use ($settings,$mail) {
                $mail->configure();
                $url = rtrim(config('app.url'),'/').route($settings['prefix'].'.reset',['token'=>$token,'email'=>$account->email],false);
                Notification::route('mail',$account->email)->notify(new AccountPasswordReset($url,$settings['label']));
            });
        } catch (\Throwable $error) {
            // Keep delivery failures and account existence private.
        }

        return back()->with('status','Si existe una cuenta con ese correo, recibirás un enlace para recuperar tu contraseña.');
    }

    public function reset(Request $request)
    {
        $settings = $this->settings($request);
        $request->merge(['email'=>strtolower(trim((string)$request->input('email')))]);
        $data = $request->validate(['email'=>'required|email|max:254','token'=>'required|string',
            'password'=>['required','string','confirmed','min:'.$settings['minimum'],'max:128']]);
        $result = Password::broker($settings['broker'])->reset($data,function ($account,$password) {
            $account->forceFill(['password'=>Hash::make($password),'remember_token'=>Str::random(60)])->save();
        });
        if ($result !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email'=>'El enlace no es válido o ha caducado. Solicita otro.']);
        }
        return redirect()->route($settings['login'])->with('status','Contraseña actualizada. Ingresa con tu nueva contraseña.');
    }
}
