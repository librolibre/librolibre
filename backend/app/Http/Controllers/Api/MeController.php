<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PrivacyConsentRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\OwnUserResource;
use App\Models\Language;
use App\Services\AccountService;
use App\Services\GeocodingService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
// Aliased: "Response" is already Scramble's attribute above
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * The logged-in user's own account (/me). Everything is implemented:
 * show, update, acceptPrivacyConsent and updatePhoto (#27); destroy (#29), through AccountService.
 */
#[Group('Profile')]
class MeController extends Controller
{
    /**
     * Obtener mi perfil
     *
     * Datos del usuario que ha iniciado sesión, incluidos el email, la zona y el rol.
     */
    public function show(Request $request): OwnUserResource
    {
        return new OwnUserResource($request->user());
    }

    /**
     * Editar mi perfil
     *
     * RF-04. Solo se cambian los campos enviados; el nombre de usuario no se puede cambiar. Las coordenadas se redondean antes de guardarse.
     * Con `postal_code` y sin `location`, las coordenadas se calculan con Google Maps; si no encuentra
     * el código postal, devuelve `422` y no se guarda nada.
     */
    public function update(UpdateProfileRequest $request, GeocodingService $geocoding): OwnUserResource
    {
        $user = $request->user();
        $data = $request->validated(); // only the keys that were sent AND passed validation

        // 1. Location, decided before saving anything (a 422 must leave the user untouched)
        if (array_key_exists('location', $data)) {
            $user->latitude = $data['location'] === null ? null : round((float) $data['location']['latitude'], 2);
            $user->longitude = $data['location'] === null ? null : round((float) $data['location']['longitude'], 2);
        } elseif (isset($data['postal_code'])) {
            $coordinates = $geocoding->coordinatesFor($data['postal_code']);

            if ($coordinates === null) {
                throw ValidationException::withMessages(['postal_code' => 'No encontramos ese código postal.']);
            }

            $user->latitude = round($coordinates['lat'], 2);
            $user->longitude = round($coordinates['lng'], 2);
        }

        // 2. Simple fields, only the keys that were sent (status, strikes and role are never here)
        $user->fill(Arr::only($data, ['description', 'postal_code']));

        // 3. Save
        $user->save();

        if (array_key_exists('languages', $data)) {
            $user->languages()->sync(Language::whereIn('code', $data['languages'])->pluck('id'));
        }

        // 5. Fresh copy, so the response includes the new languages
        return new OwnUserResource($user->fresh());
    }

    /**
     * Eliminar mi cuenta
     *
     * RF-05, RN-16. La cuenta se anonimiza en lugar de borrarse: se sustituyen el email, el usuario
     * y el identificador de Google, se borran los datos personales y la foto, sus libros se retiran
     * del catálogo, se eliminan sus bloqueos y se revocan todas sus sesiones. Si vuelve a entrar con
     * Google, se crea una cuenta nueva. La confirmación («¿Seguro?») la pide el front end.
     */
    public function destroy(Request $request, AccountService $accounts): HttpResponse
    {
        $accounts->delete($request->user());

        return response()->noContent();
    }

    /**
     * Aceptar la política de privacidad y elegir el nombre de usuario
     *
     * Primer acceso (Si es la primera vez que accede con Google). Guarda la fecha y hora de la aceptación
     * y el nombre de usuario, que es público y permanente. Si ya la había aceptado, no cambia nada.
     */
    public function acceptPrivacyConsent(PrivacyConsentRequest $request): HttpResponse
    {
        $user = $request->user();

        // The first date is kept: it proves when consent was given
        if ($user->privacy_accepted_at === null) {
            $user->username = $request->validated('username');
            $user->privacy_accepted_at = now();

            try {
                $user->save();
            } catch (UniqueConstraintViolationException) {
                // Someone else chose it between the validation and now
                throw ValidationException::withMessages(['username' => PrivacyConsentRequest::USERNAME_TAKEN]);
            }
        }

        return response()->noContent();
    }

    /**
     * Cambiar mi foto de perfil
     *
     * Guarda la foto (JPG o PNG, máximo 2 MB) y devuelve el perfil con la nueva `photo_url`.
     * La foto anterior se borra.
     */
    public function updatePhoto(Request $request): OwnUserResource
    {
        $request->validate([
            /** JPG o PNG, máximo 2 MB. */
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        $user = $request->user();
        $disk = config('filesystems.photos_disk');
        $oldPath = $user->photo_path;

        $user->photo_path = $request->file('photo')->store('profile-photos', $disk);
        $user->save();

        // The old file is deleted only after the new one is saved, so a failed upload keeps the old photo
        if ($oldPath !== null) {
            Storage::disk($disk)->delete($oldPath);
        }

        return new OwnUserResource($user->fresh());
    }
}
