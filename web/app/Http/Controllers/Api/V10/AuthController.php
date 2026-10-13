<?php

namespace App\Http\Controllers\Api\V10;

use Illuminate\Validation\Rules\Password as PasswordRule;
use App\Enums\Status;
use App\Enums\UserType;
use App\Http\Middleware\UserTypeMiddleware;
use App\Http\Controllers\Controller;
use App\Http\Requests\Merchant\OtpRequest;
use App\Http\Requests\Profile\UpdatePasswordRequest;
use App\Http\Requests\Profile\UpdateRequest;
use App\Http\Resources\v10\DeliverymanUserResource;
use App\Http\Resources\v10\UserResource;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;
use App\Repositories\MerchantProfile\MerchantProfileInterface;
use App\Repositories\Profile\ProfileInterface;
use Illuminate\Http\Request;
use App\Traits\ApiReturnFormatTrait;
use App\Repositories\Merchant\MerchantInterface;
use App\Http\Requests\Merchant\SignUpRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    use ApiReturnFormatTrait;

    protected $merchantRepo;
    protected $profileRepo;
    protected $merchantProfile;
    public function __construct(MerchantInterface $merchantRepo,ProfileInterface $profileRepo,MerchantProfileInterface $merchantProfile)
    {
        $this->merchantRepo = $merchantRepo;
        $this->profileRepo = $profileRepo;
        $this->merchantProfile = $merchantProfile;
    }


    public function register(Request $request)
    {
        $validator = new SignUpRequest();
        $validator = Validator::make($request->all(), $validator->rules());

        if ($validator->fails()) {
            return $this->responseWithError(__('merchant.signup_validation_error'), ['message' => $validator->errors()], 422);
        }
        if($this->merchantRepo->signUpStore($request)){
            return $this->responseWithSuccess(__('merchant.added_msg'), ['mobile'=>$request->mobile], 200);
        }else{
            return $this->responseWithError(__('merchant.error_msg'), [], 500);
        }
    }

    public function otpVerification(OtpRequest $request)
    {
        $result     = $this->merchantRepo->otpVerification($request);
        if ($result instanceof User) {
            // Le repository a validé CE compte sous verrou. Une seconde recherche
            // par téléphone pouvait connecter son homonyme chez un autre transporteur.
            Auth::login($result);
            return $this->responseWithSuccess(__('auth.signin_msg'), ['token' => $result->createToken($result->mobile, UserTypeMiddleware::abilitiesFor($result))->plainTextToken,'user'=>new UserResource($result)], 200);
        } elseif ($result === 0) {
            // Revue 2026-10-13 : un code faux est un refus — `success: false`,
            // comme le statut 401 le dit déjà ; le socle répondait « succès ».
            return $this->responseWithError(__('auth.invalid_otp'), [], 401);
        } else {
            return $this->responseWithError(__('auth.error_msg'), [], 500);
        }
    }

    public function resendOTP(Request $request)
    {
        // Revue 2026-10-13 : le socle déréférençait le compte sans le vérifier —
        // un numéro sans inscription en attente répondait 500. On le dit en 422.
        // (`register` dit déjà, par sa règle `unique`, si un numéro est inscrit.)
        $validator = Validator::make($request->all(), ['mobile' => 'required|string|max:20']);
        if ($validator->fails()) {
            return $this->responseWithError(__('auth.validation_error'), ['message' => $validator->errors()], 422);
        }
        if (!User::companywise()->where('mobile', $request->mobile)
            ->where('user_type', UserType::MERCHANT)->where('status', Status::ACTIVE)->exists()) {
            return $this->responseWithError(__('auth.otp_unknown_mobile'), [], 422);
        }

        if($this->merchantRepo->resendOTP($request)){
            return $this->responseWithSuccess(__('auth.resend_otp_msg'), ['mobile'=>$request->mobile], 200);
        }else{
            return $this->responseWithError(__('auth.error_msg'), [], 500);
        }
    }

    public function signin(Request $request)
    {

        $attr = $request->validate([
            'merchant_id'     => 'required|string',
            'password'  => 'required|string|min:6'
        ]);
 
        $attr = ['unique_id'=>$request->get('merchant_id'),'password'=>$request->get('password')];
      
        if (!Auth::attempt($attr)) {
            return $this->responseWithError(__('auth.credentials_msg'), [], 401);
        }
        if(Auth::user() && Auth::user()->user_type != UserType::MERCHANT):
            return $this->responseWithError(__('auth.credentials_msg'), [], 401);
        endif;
        // S145 — un compte désactivé par son transporteur n'obtient plus de jeton (la connexion web l'exigeait déjà,
        // `LoginController::credentials()`). Le refus se dit après le mot de passe juste (S142).
        if ((int) Auth::user()->status !== Status::ACTIVE) {
            return $this->responseWithError(__('auth.failed'), [], 403);
        }
        
        return $this->responseWithSuccess(__('auth.signin_msg'), ['token' => auth()->user()->createToken($request->merchant_id, UserTypeMiddleware::abilitiesFor(auth()->user()))->plainTextToken,'user'=>new UserResource(auth()->user())], 200);

    }

    public function deliveryManLogin(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'driver_id'     => 'required|string',
            'password'      => 'required|string|min:6'
        ]);
 
        if ($validator->fails()) {
            return $this->responseWithError(__('auth.credentials_msg'), ['message' => $validator->errors()], 422);
        }
 
        $attr = ['unique_id'=>$request->get('driver_id'),'password'=>$request->get('password')];
          
        if (!Auth::attempt($attr)) {
            return $this->responseWithError(__('auth.credentials_msg'), [], 401);
        }

        if(Auth::user() && Auth::user()->user_type != UserType::DELIVERYMAN):
            return $this->responseWithError(__('auth.credentials_msg'), [], 401);
        endif;
        // S145 — un compte désactivé par son transporteur n'obtient plus de jeton (la connexion web l'exigeait déjà,
        // `LoginController::credentials()`). Le refus se dit après le mot de passe juste (S142).
        if ((int) Auth::user()->status !== Status::ACTIVE) {
            return $this->responseWithError(__('auth.failed'), [], 403);
        }

        return $this->responseWithSuccess(__('auth.signin_msg'), ['token' => auth()->user()->createToken($request->driver_id, UserTypeMiddleware::abilitiesFor(auth()->user()))->plainTextToken,'user'=>new  DeliverymanUserResource(auth()->user())], 200);

    }

    public function profile()
    {
        return $this->responseWithSuccess(__('auth.profile_msg'), ['user'=>new UserResource(auth()->user())], 200);
    }

    /**
     * S136 — renouvelle le jeton de CET appareil. Le socle supprimait tous les jetons du compte :
     * rafraîchir sur le téléphone déconnectait la tablette du même marchand.
     */
    public function refresh(Request $request)
    {
        $user   = $request->user();
        $ancien = $user->currentAccessToken();
        $jeton  = $user->createToken(
            $ancien instanceof PersonalAccessToken ? $ancien->name : (string) $user->mobile,
            UserTypeMiddleware::abilitiesFor($user)
        )->plainTextToken;
        if ($ancien instanceof PersonalAccessToken) {
            $ancien->delete();
        }
        return $this->responseWithSuccess(__('auth.token_refresh'), ['token' => $jeton], 200);
    }

    /**
     * S136 — ferme la session de CET appareil seulement. Fermer tous les accès est le rôle du
     * changement de mot de passe (S135).
     */
    public function logout(Request $request)
    {
        $jeton = $request->user()->currentAccessToken();
        if ($jeton instanceof PersonalAccessToken) {
            $jeton->delete();
        }
        return $this->responseWithSuccess(__('auth.token_delete'), [], 200);
    }

    public function updatePassword(Request $request)
    {
        $validator = new UpdatePasswordRequest();
        $validator = Validator::make($request->all(), $validator->rules());

        if ($validator->fails()) {
            return $this->responseWithError(__('auth.validation_error'), ['message' => $validator->errors()], 422);
        }
        $result = $this->profileRepo->updatePassword(auth()->user()->id, $request);
        if($result == 1){
            return $this->responseWithSuccess(__('auth.password_update'), [], 200);
        }
        elseif($result == 0){
            return $this->responseWithError(__('auth.password_old'), [], 422);
        }
        else
        {
            return $this->responseWithError(__('auth.error_msg'), [], 500);
        }
    }

    public function profileUpdate(Request $request)
    {
        $validator = new UpdateRequest();
        // Revue 2026-10-13 — `MerchantProfileRepository::update()` réécrit `mobile`,
        // `email` et `business_name` tels que reçus ; `UpdateRequest` (partagé avec le
        // profil du back-office) ne valide que `name` et `address`. L'app envoie les
        // cinq champs : un téléphone vidé devenait `null` (plus de SMS ni de code), une
        // adresse de courriel vidée aussi. Les trois sont exigés ici, dans la forme
        // rangée de S133 (`2290197010007`), et uniques hors du compte lui-même.
        $utilisateur = auth()->user();
        $validator = Validator::make($request->all(), $validator->rules() + [
            'mobile'        => ['required', 'regex:/^2290[1-9]\d{8}$/', Rule::unique('users', 'mobile')->ignore($utilisateur->id)],
            'email'         => ['required', 'email', 'max:191', Rule::unique('users', 'email')->ignore($utilisateur->id)],
            'business_name' => ['required', 'string', 'max:191'],
        ]);

        if ($validator->fails()) {
            return $this->responseWithError(__('auth.validation_error'), ['message' => $validator->errors()], 422);
        }
        if($this->merchantProfile->update(auth()->user()->id, $request)){
            return $this->responseWithSuccess(__('auth.profile_update'), [], 200);
        }else{
            return $this->responseWithError(__('auth.error_msg'), [], 500);
        }
    }

    public function sendPasswordResetLinkEmail(Request $request) {
        $request->validate(['email' => 'required|email']);

        // S147 : une seule réponse, que l'adresse ait un compte, n'en ait pas, ou ait déjà reçu un lien
        // (« throttled » ne vise qu'un compte qui existe) — sinon la route dit quelles adresses sont inscrites.
        Password::sendResetLink($request->only('email'));

        return $this->responseWithSuccess(__('auth.password_reset_link'), ['message' => __('passwords.sent_neutral')], 200);
    }

    public function resetPassword(Request $request) {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', PasswordRule::defaults()], // S134 : même règle que tout mot de passe neuf
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($password)
                ])->setRememberToken(Str::random(60));

                $user->save();

                event(new PasswordReset($user));
            }
        );

        if($status == Password::PASSWORD_RESET) {
            return $this->responseWithSuccess(__('auth.password_reset'), ['message' => __($status)], 200);

        } else {
            throw ValidationException::withMessages([
                'email' => __($status)
            ]);
        }
    }

}
