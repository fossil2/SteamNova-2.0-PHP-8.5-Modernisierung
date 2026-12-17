
{block name="title" prepend}{$LNG.siteTitleRegister}{/block}
{block name="content"}

<script>
{literal}

function registerSubmit() {
    const $form = $('#registerForm');
    const $button = $('#registerButton');
    const $messages = $('#registerMessages');

    const serverError = $form.attr('data-error-message');
    const captchaEnabled = $form.attr('data-recaptcha-enabled') === '1';

    let recaptchaResponse = '';
    let registrationComplete = false;

    // Sichere Ausgabe der Registrierungsmeldungen
    function showMessage(message, type) {
        $('<div>')
            .addClass('alert alert-' + type + ' fs-6 py-1 my-1')
            .text(message)
            .appendTo($messages);
    }

    // reCAPTCHA zurücksetzen
    function resetCaptcha() {
        if (captchaEnabled && typeof grecaptcha !== 'undefined') {
            grecaptcha.reset();
        }
    }

    // Mehrfaches Absenden verhindern
    if ($button.prop('disabled')) {
        return;
    }

    // Nur Registrierungsmeldungen entfernen
    $messages.empty();

    // reCAPTCHA überprüfen
    if (captchaEnabled) {
        if (typeof grecaptcha === 'undefined') {
            showMessage(serverError, 'danger');
            return;
        }

        try {
            recaptchaResponse = grecaptcha.getResponse();
        } catch (error) {
            showMessage(serverError, 'danger');
            return;
        }
    }

    // Button während der Anfrage deaktivieren
    $button.prop('disabled', true);

    // Registrierung absenden
    $.ajax({
        type: 'POST',
        url: 'index.php?page=register&mode=send&ajax=1',
        dataType: 'json',

        data: {
            userName: $('#username').val(),
            password: $('#password').val(),
            email: $('#email').val(),
            secretQuestion: $('#secretQuestion').val(),
            secretQuestionAnswer: $('#secretQuestionAnswer').val(),
            language: $('#language').val() || $form.attr('data-language'),
            rules: $('#rules').is(':checked'),
            referralID: $('#referralID').val(),
            'g-recaptcha-response': recaptchaResponse,
            csrfToken: $('#csrfToken').val()
        },

        success: function(data) {

            // Ungültige Serverantwort
            if (!data || typeof data !== 'object') {
                showMessage(serverError, 'danger');
                return;
            }

            // Registrierung fehlgeschlagen
            if (data.status === 'fail') {

                let messageFound = false;

                $.each(data, function(key, message) {
                    if (key !== 'status' && typeof message === 'string') {
                        showMessage(message, 'danger');
                        messageFound = true;
                    }
                });

                if (!messageFound) {
                    showMessage(serverError, 'danger');
                }

            // Registrierung mit E-Mail-Verifizierung erfolgreich
            } else if (data.status === 'success') {

                if (typeof data.successMessage === 'string') {
                    showMessage(data.successMessage, 'success');
                    registrationComplete = true;
                } else {
                    showMessage(serverError, 'danger');
                }

            // Registrierung ohne E-Mail-Verifizierung
            } else if (data.status === 'redirect') {

                // Nur vorgesehene Aktivierungsseite zulassen
                if (
                    typeof data.url === 'string' &&
                    data.url.indexOf('index.php?page=vertify&') === 0
                ) {
                    registrationComplete = true;
                    window.location.assign(data.url);
                } else {
                    showMessage(serverError, 'danger');
                }

            // Unbekannter Rückgabestatus
            } else {
                showMessage(serverError, 'danger');
            }
        },

        // PHP-, Server-, Netzwerk- oder JSON-Fehler
        error: function() {
            showMessage(serverError, 'danger');
        },

        // AJAX-Anfrage abgeschlossen
        complete: function() {

            // Erneute Registrierung bei einem Fehler ermöglichen
            if (!registrationComplete) {
                $button.prop('disabled', false);

                try {
                    resetCaptcha();
                } catch (error) {
                    // Captcha ist möglicherweise noch nicht geladen.
                }
            }
        }
    });
}

{/literal}
</script>

<!-- ========================================= -->
<!-- STEAMNOVA 2.0 REGISTER - U700 DESIGN       -->
<!-- FIX 015 - Sichere Registrierung          -->
<!-- ========================================= -->

<div class="u700-register-wrapper">

    <div class="u700-register-panel">

        <h1 class="u700-register-title">
            {$LNG.siteTitleRegister}
        </h1>

        <form id="registerForm"
              action="index.php?page=register"
              method="post"
              novalidate
              onsubmit="event.preventDefault(); registerSubmit();"
              data-language="{$lang|escape:'html'}"
              data-error-message="{$LNG.registerErrorServer|default:'A technical error occurred during registration.'|escape:'html'}"
              data-recaptcha-enabled="{if $recaptchaEnable && $use_recaptcha_on_register}1{else}0{/if}">

            <!-- CSRF-Schutz -->
            <input id="csrfToken"
                   type="hidden"
                   name="csrfToken"
                   value="{$csrfToken|escape:'html'}">

            <input type="hidden"
                   value="send"
                   name="mode">

            <input id="referralID"
                   type="hidden"
                   value="{$referralData.id|escape:'html'}"
                   name="referralID">

            <!-- Universum -->
            <label for="universe">
                {$LNG.universe}
            </label>

            <select class="u700-input"
                    name="uni"
                    id="universe">

                {html_options options=$universeSelect selected=$UNI}

            </select>

            <!-- Benutzername -->
            <label for="username">
                {$LNG.registerUsername}
            </label>

            <input id="username"
                   type="text"
                   name="userName"
                   class="u700-input"
                   autocomplete="username">

            <small class="u700-note">
                {$LNG.registerUsernameDesc}
            </small>

            <!-- Passwort -->
            <label for="password">
                {$LNG.registerPassword}
            </label>

            <input id="password"
                   type="password"
                   name="password"
                   class="u700-input"
                   autocomplete="new-password">

            <small class="u700-note">
                {$registerPasswordDesc}
            </small>

            <!-- E-Mail -->
            <label for="email">
                {$LNG.registerEmail}
            </label>

            <input id="email"
                   type="email"
                   name="email"
                   class="u700-input"
                   autocomplete="email">

            <small class="u700-note">
                {$LNG.registerEmailDesc}
            </small>

            <!-- Sicherheitsfrage -->
            <label for="secretQuestion">
                {$LNG.registerSecretQuestionText}
            </label>

            <select id="secretQuestion"
                    name="secretQuestion"
                    class="u700-input">

                {foreach $LNG.registerSecretQuestionArray as $id => $currentQuestion}

                    <option value="{$id|escape:'html'}">
                        {$currentQuestion|escape:'html'}
                    </option>

                {/foreach}

            </select>

            <!-- Antwort auf Sicherheitsfrage -->
            <label for="secretQuestionAnswer">
                {$LNG.registerSecretQuestionAnswerText}
            </label>

            <input id="secretQuestionAnswer"
                   type="text"
                   name="secretQuestionAnswer"
                   class="u700-input"
                   autocomplete="off">

            <!-- Sprachauswahl -->
            {if count($languages) > 1}

                <label for="language">
                    {$LNG.registerLanguage}
                </label>

                <select id="language"
                        name="language"
                        class="u700-input">

                    {html_options options=$languages selected=$lang}

                </select>

            {else}

                <input id="language"
                       type="hidden"
                       name="language"
                       value="{$lang|escape:'html'}">

            {/if}

            <!-- Empfehlung -->
            {if !empty($referralData.name)}

                <label>
                    {$LNG.registerReferral}
                </label>

                <span class="text">
                    {$referralData.name|escape:'html'}
                </span>

            {/if}

            <!-- reCAPTCHA -->
            {if $recaptchaEnable && $use_recaptcha_on_register}

                <label>
                    {$LNG.registerCaptcha}
                </label>

                <div class="g-recaptcha"
                     data-sitekey="{$recaptchaPublicKey|escape:'html'}">
                </div>

            {/if}

            <!-- Spielregeln -->
            <label class="remember">

                <input type="checkbox"
                       name="rules"
                       id="rules">

                {$registerRulesDesc}

            </label>

            <!-- Registrierungsmeldungen -->
            <div id="registerMessages"
                 role="status"
                 aria-live="polite">
            </div>

            <!-- Registrierungsbutton -->
            <button id="registerButton"
                    type="submit"
                    class="u700-btn u700-btn-full">

                {$LNG.buttonRegister}

            </button>

        </form>

    </div>

</div>

{/block}

{block name="script" append}

    {if $recaptchaEnable && $use_recaptcha_on_register}

        <script src="https://www.google.com/recaptcha/api.js?hl={$lang|escape:'url'}"></script>

    {/if}

    <script src="./scripts/base/avoid_submit_on_refresh.js"></script>

{/block}
