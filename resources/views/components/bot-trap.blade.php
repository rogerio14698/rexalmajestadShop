{{-- El señuelo permanece en el formulario aunque esté oculto; FormTrap comprueba su valor y el token. --}}
<div class="checkout-form__honeypot" aria-hidden="true" hidden>
    <label>Sitio web <input type="text" name="{{ \App\Support\FormTrap::HONEYPOT_FIELD }}" value="" tabindex="-1" autocomplete="off"></label>
</div>
<input type="hidden" name="{{ \App\Support\FormTrap::TOKEN_FIELD }}" value="{{ \App\Support\FormTrap::issue() }}">
