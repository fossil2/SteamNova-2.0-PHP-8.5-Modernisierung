<table class="table table-dark table-gow table-sm fs-12">
    <tbody>
        <tr><th class="text-center" colspan="2">{$LNG.op_email_change_heading|escape:'html'}</th></tr>
        <tr>
            <td>{$LNG.op_permanent_email_adress|escape:'html'}</td>
            <td>{$emailChangeCurrent|escape:'html'}</td>
        </tr>
        {if $emailChangeLegacy}
            <tr><td colspan="2">{$LNG.op_email_change_legacy|escape:'html'}</td></tr>
        {/if}
        {if !$emailChangeAllowed}
            <tr><td colspan="2">{$LNG.op_email_change_no_address|escape:'html'}</td></tr>
        {/if}
        {if $emailChangeAllowed && !$emailChangeMailActive}
            <tr><td colspan="2">{$LNG.op_email_change_mail_disabled|escape:'html'}</td></tr>
        {/if}
        {if $emailChangePending}
            <tr>
                <td>{$LNG.op_email_change_pending|escape:'html'}</td>
                <td>{$emailChangeNew|escape:'html'}</td>
            </tr>
            <tr>
                <td>{$LNG.op_email_change_expires|escape:'html'}</td>
                <td>{$emailChangeExpires|escape:'html'}</td>
            </tr>
        {/if}
    </tbody>
</table>

{if $emailChangeAllowed && $emailChangeMailActive}
<form action="game.php?page=settings" method="post">
    <input type="hidden" name="mode" value="emailChange">
    <input type="hidden" name="csrfToken" value="{$emailChangeRequestCsrf|escape:'html'}">
    <input type="hidden" name="emailChangeAction" value="request">
    <table class="table table-dark table-gow table-sm fs-12">
        <tbody>
            <tr><th colspan="2">{if $emailChangePending}{$LNG.op_email_change_resend|escape:'html'}{else}{$LNG.op_email_change_request|escape:'html'}{/if}</th></tr>
            <tr><td colspan="2">{$LNG.op_email_change_instruction|escape:'html'}</td></tr>
            <tr>
                <td><label for="settings-email-new">{$LNG.op_email_change_new_address|escape:'html'}</label></td>
                <td><input class="form-control bg-dark text-white text-center" id="settings-email-new" name="emailChangeAddress" type="email" maxlength="64" autocomplete="email" value="{$emailChangeNew|escape:'html'}" required></td>
            </tr>
            <tr>
                <td><label for="settings-email-request-password">{$LNG.op_old_pass|escape:'html'}</label></td>
                <td><input class="form-control bg-dark text-white text-center" id="settings-email-request-password" name="emailChangePassword" type="password" autocomplete="current-password" required></td>
            </tr>
            <tr><td colspan="2"><button class="btn btn-primary w-100" type="submit">{if $emailChangePending}{$LNG.op_email_change_resend|escape:'html'}{else}{$LNG.op_email_change_request|escape:'html'}{/if}</button></td></tr>
        </tbody>
    </table>
</form>
{/if}

{if $emailChangeAllowed && $emailChangePending}
<form action="game.php?page=settings" method="post">
    <input type="hidden" name="mode" value="emailChange">
    <input type="hidden" name="csrfToken" value="{$emailChangeConfirmCsrf|escape:'html'}">
    <input type="hidden" name="emailChangeAction" value="confirm">
    <table class="table table-dark table-gow table-sm fs-12">
        <tbody>
            <tr><th colspan="2">{$LNG.op_email_change_confirm|escape:'html'}</th></tr>
            <tr>
                <td><label for="settings-email-code-old">{$LNG.op_email_change_old_code|escape:'html'}</label></td>
                <td><input class="form-control bg-dark text-white" id="settings-email-code-old" name="emailChangeOldCode" type="text" maxlength="64" autocomplete="off" spellcheck="false" required></td>
            </tr>
            <tr>
                <td><label for="settings-email-code-new">{$LNG.op_email_change_new_code|escape:'html'}</label></td>
                <td><input class="form-control bg-dark text-white" id="settings-email-code-new" name="emailChangeNewCode" type="text" maxlength="64" autocomplete="off" spellcheck="false" required></td>
            </tr>
            <tr>
                <td><label for="settings-email-confirm-password">{$LNG.op_old_pass|escape:'html'}</label></td>
                <td><input class="form-control bg-dark text-white text-center" id="settings-email-confirm-password" name="emailChangePassword" type="password" autocomplete="current-password" required></td>
            </tr>
            <tr><td colspan="2">{$LNG.op_email_change_signout|escape:'html'}</td></tr>
            <tr><td colspan="2"><button class="btn btn-primary w-100" type="submit">{$LNG.op_email_change_confirm|escape:'html'}</button></td></tr>
        </tbody>
    </table>
</form>

<form action="game.php?page=settings" method="post">
    <input type="hidden" name="mode" value="emailChange">
    <input type="hidden" name="csrfToken" value="{$emailChangeCancelCsrf|escape:'html'}">
    <input type="hidden" name="emailChangeAction" value="cancel">
    <table class="table table-dark table-gow table-sm fs-12">
        <tbody>
            <tr>
                <td><label for="settings-email-cancel-password">{$LNG.op_old_pass|escape:'html'}</label></td>
                <td><input class="form-control bg-dark text-white text-center" id="settings-email-cancel-password" name="emailChangePassword" type="password" autocomplete="current-password" required></td>
            </tr>
            <tr><td colspan="2"><button class="btn btn-secondary w-100" type="submit">{$LNG.op_email_change_cancel|escape:'html'}</button></td></tr>
        </tbody>
    </table>
</form>
{/if}
