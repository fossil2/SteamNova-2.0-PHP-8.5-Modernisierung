{block name="title" prepend}{if $lang == 'de'}Passwort vergessen{else}Forgot password{/if}{/block}
{block name="content"}
<script src="scripts/base/password-feedback.js?v=2d1" defer></script>
<div class="u700-register-wrapper">
<div class="u700-register-panel">
<h1 class="u700-register-title">{if $lang == 'de'}Passwort zurücksetzen{else}Reset password{/if}</h1>
<p>{if $lang == 'de'}Für reguläre Spieler mit unveränderter E-Mail-Adresse. Administratorkonten sind ausgenommen.{else}For ordinary players with a settled email address. Administrator accounts are excluded.{/if}</p>
{if $mailEnable}
<form action="index.php?page=lostPassword&amp;mode=send" method="post">
<input type="hidden" name="csrfToken" value="{$requestCsrf|escape:'html'}">
<label for="requestUni">{$LNG.universe}</label>
<select id="requestUni" name="uni" class="u700-input">{html_options options=$universeSelect selected=$UNI}</select>
<label for="resetUser">{if $lang == 'de'}Spielername{else}Username{/if}</label>
<input id="resetUser" type="text" name="username" class="u700-input" autocomplete="username" required maxlength="100">
<label for="resetEmail">E-Mail</label>
<input id="resetEmail" type="email" name="email" class="u700-input" autocomplete="email" required maxlength="64">
<button class="u700-btn" type="submit">{if $lang == 'de'}Code anfordern{else}Request code{/if}</button>
</form>
<hr>
{/if}
<form action="index.php?page=lostPassword&amp;mode=confirm" method="post">
<input type="hidden" name="csrfToken" value="{$redeemCsrf|escape:'html'}">
<h2>{if $lang == 'de'}Code einlösen{else}Redeem code{/if}</h2>
<label for="redeemUni">{$LNG.universe}</label>
<select id="redeemUni" name="uni" class="u700-input">{html_options options=$universeSelect selected=$UNI}</select>
<label for="resetCode">{if $lang == 'de'}Einmalcode (30 Minuten gültig){else}One-time code (valid for 30 minutes){/if}</label>
<input id="resetCode" class="u700-input" type="text" name="code" autocomplete="one-time-code" minlength="64" maxlength="64" required>
<label for="resetPassword">{if $lang == 'de'}Neues Passwort{else}New password{/if}</label>
<input id="resetPassword" class="u700-input" type="password" name="password" autocomplete="new-password" data-password-reveal required>
<label for="resetPassword2">{if $lang == 'de'}Passwort wiederholen{else}Repeat password{/if}</label>
<input id="resetPassword2" class="u700-input" type="password" name="password2" autocomplete="new-password" data-password-confirm="resetPassword" data-password-reveal required>
<button class="u700-btn" type="submit">{if $lang == 'de'}Passwort ändern{else}Change password{/if}</button>
</form>
<a href="index.php?uni={$UNI|escape:'html'}">{if $lang == 'de'}Zurück zur Anmeldung{else}Back to sign in{/if}</a>
</div>
</div>
{/block}
