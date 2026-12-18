{block name="title" prepend}{$LNG.siteTitleIndex}{/block}
{block name="content"}

{literal}
<script>
$(function () {
    var $form = $('#login'), $button = $('#loginButton'), $message = $('#loginMessages');
    $form.on('submit', function (e) {
        e.preventDefault();
        if ($button.prop('disabled')) return;
        $message.empty();
        var captcha = $form.data('captcha') === 1;
        var response = captcha && typeof grecaptcha !== 'undefined' ? grecaptcha.getResponse() : '';
        $button.prop('disabled', true);
        $.ajax({type: 'POST', url: 'index.php?page=login&mode=validate&ajax=1', dataType: 'json',
            data: {userEmail: $('#userEmail').val(), password: $('#password').val(),
                remember: $('#rememberPlayer').is(':checked') ? '1' : '0',
                g_recaptcha_response: response, csrfToken: $('#csrfToken').val(), universe: $('#universe').val()},
            success: function (data) {
                if (data.status === 'redirect') { location.href = 'game.php'; return; }
                $.each(data, function (key, value) { if (key !== 'status') $('<div>').text(value).appendTo($message); });
                if (captcha && typeof grecaptcha !== 'undefined') grecaptcha.reset();
            },
            error: function () { $message.text($form.data('error')); },
            complete: function () { $button.prop('disabled', false); }
        });
    });
});
</script>
{/literal}


<!-- ============================= -->
<!-- 🔵 NEUES U700 LOGIN LAYOUT   -->
<!-- ============================= -->

<div class="u700-wrapper">

    <!-- ============================= -->
    <!-- 🔵 LINKES PANEL (INFO)       -->
    <!-- ============================= -->
    <div class="u700-panel u700-left">
        <h1 class="u700-title">{sprintf($LNG.loginWelcome, $gameName)}</h1>
        <h2 class="u700-sub">{$LNG.login1}</h2>

        <p class="u700-desc">
            {sprintf($LNG.loginServerDesc, $gameName)}
        </p>

        <a href="index.php?page=register" class="u700-btn">
            {$LNG.buttonRegister}
        </a>
    </div>


    <!-- ============================= -->
    <!-- 🔵 RECHTES PANEL (LOGIN)     -->
    <!-- ============================= -->
    <div class="u700-panel u700-right">

        <h2>{$LNG.loginHeader}</h2>

        <form id="login" action="index.php?page=login&amp;mode=validate&amp;ajax=1" method="post" data-captcha="{if $recaptchaEnable && $use_recaptcha_on_login}1{else}0{/if}" data-error="{if $lang == 'de'}Anmeldung derzeit nicht möglich.{else}Login currently unavailable.{/if}">

            <input type="hidden" id="csrfToken" name="csrfToken" value="{$csrfToken|escape:'html'}">

            <select class="u700-input" name="universe" id="universe">
                {foreach $universeSelect as $universeID => $currentUniverse}
                    <option value="{$universeID}" {if $universeID == $UNI}selected{/if}>
                        {$currentUniverse}
                    </option>
                {/foreach}
            </select>

            <input class="u700-input" id="userEmail" type="text"
                   name="userEmail" placeholder="{$LNG.login_email}" autocomplete="username" required>

            <input class="u700-input" id="password" type="password"
                   name="password" placeholder="{$LNG.loginPassword}" autocomplete="current-password" required>

            {if $recaptchaEnable && $use_recaptcha_on_login}
                <div class="g-recaptcha" data-sitekey="{$recaptchaPublicKey}"></div>
            {/if}

            {if $rememberEnabled}
                <label><input id="rememberPlayer" type="checkbox" name="remember" value="1"> {if $lang == 'de'}Angemeldet bleiben (30 Tage, nur Spieler){else}Remember me (30 days, players only){/if}</label>
            {/if}
            <div id="loginMessages" role="alert" class="text-danger"></div>

            <button id="loginButton"
                    class="u700-btn u700-btn-full"
                    type="submit">
                {$LNG.loginButton}
            </button>

        </form>

        {if $mailEnable}<a href="index.php?page=lostPassword&amp;uni={$UNI|escape:'html'}">{if $lang == 'de'}Passwort vergessen?{else}Forgot password?{/if}</a>{/if}
        <span class="u700-note">{$loginInfo}</span>
    </div>

</div>

{/block}

{if $recaptchaEnable && $use_recaptcha_on_login}
    {block name="script" append}
        <script src="https://www.google.com/recaptcha/api.js?hl=de"></script>
    {/block}
{/if}
