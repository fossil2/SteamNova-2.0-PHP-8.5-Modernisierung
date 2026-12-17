{block name="content"}

{literal}
<script>
$(function () {
    var $form = $('#adminLogin'), $button = $('#loginButton'), $message = $('#adminLoginMessages');
    $form.on('submit', function (e) {
        e.preventDefault();
        if ($button.prop('disabled')) return;
        $message.empty();
        var captcha = $form.data('captcha') === 1;
        var response = captcha && typeof grecaptcha !== 'undefined' ? grecaptcha.getResponse() : '';
        $button.prop('disabled', true);
        $.ajax({type: 'POST', url: 'admin.php?page=login&mode=validate&ajax=1', dataType: 'json',
            data: {password: $('#password').val(), csrfToken: $('#adminCsrf').val(), g_recaptcha_response: response},
            success: function (data) {
                if (data.status === 'redirect') { location.href = 'admin.php?page=overview'; return; }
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

	<form id="adminLogin" data-captcha="{if $recaptchaEnable && $use_recaptcha_on_admin_login}1{else}0{/if}" data-error="{if $lang == 'de'}Anmeldung derzeit nicht möglich.{else}Login currently unavailable.{/if}" style="max-width:350px;margin-top:150px;" action="admin.php?page=login&amp;mode=validate&amp;ajax=1" method="post" class="mx-auto p-3 bg-black rounded">
        <input type="hidden" id="adminCsrf" name="csrfToken" value="{$csrfToken|escape:'html'}">
		<div class="form-group my-2 text-center fs-14 fw-bold text-white">
			{$LNG.adm_login}
		</div>
		<div class="form-group my-2 fs-12 fw-bold text-white">
			<label class="my-1 text-start fw-bold w-100" for="username">{$LNG.adm_username}:</label>
			<input id="username" class="form-control user-select-none" type="text" readonly value="{$username|escape:'html'}">
		</div>
		<div class="form-group my-2 fs-12 fw-bold text-white">
			<label class="my-1 text-start fw-bold w-100" for="password">{$LNG.adm_password}:</label>
			<input id="password" class="form-control" type="password" name="password" autocomplete="current-password" required>
		</div>
		{if $recaptchaEnable && $use_recaptcha_on_admin_login}
			<div style="overflow:hidden;" class="g-recaptcha form-group w-100 fs-6 my-2 mx-auto d-flex justify-content-center" data-sitekey="{$recaptchaPublicKey}"></div>
		{/if}
		<div class="form-group my-2 fs-12 fw-bold text-white d-flex flex-column">
			<div id="adminLoginMessages" role="alert" class="text-danger"></div>
            <input id="loginButton" class="btn btn-block w-100 btn-primary text-white" type="submit" value="{$LNG.adm_absenden}">
		</div>
	</form>


	{if $recaptchaEnable && $use_recaptcha_on_admin_login}
			<script type="text/javascript" src="https://www.google.com/recaptcha/api.js?hl=tr"></script>
	{/if}

{/block}
