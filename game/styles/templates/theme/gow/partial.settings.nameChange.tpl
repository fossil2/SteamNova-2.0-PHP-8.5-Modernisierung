<table class="table table-dark table-gow table-sm fs-12">
    <tbody>
        <tr><th class="text-center" colspan="2">{$LNG.op_name_change_title|escape:'html'}</th></tr>
        <tr>
            <td>{$LNG.op_username|escape:'html'}</td>
            <td>{$username|escape:'html'}</td>
        </tr>
        {if !$nameChangeAllowed}
            <tr><td colspan="2">{$LNG.op_change_name_pro_week|escape:'html'}</td></tr>
        {/if}
    </tbody>
</table>
{if $nameChangeAllowed}
<form action="game.php?page=settings" method="post">
    <input type="hidden" name="mode" value="nameChange">
    <input type="hidden" name="csrfToken" value="{$nameChangeCsrf|escape:'html'}">
    <table class="table table-dark table-gow table-sm fs-12">
        <tbody>
            <tr><td colspan="2">{$LNG.op_name_change_note|escape:'html'}</td></tr>
            <tr>
                <td><label for="settings-new-name">{$LNG.op_name_change_new|escape:'html'}</label></td>
                <td><input class="form-control bg-dark text-white" id="settings-new-name" name="newUsername" type="text" maxlength="32" autocomplete="off" required></td>
            </tr>
            <tr>
                <td><label for="settings-name-password">{$LNG.op_old_pass|escape:'html'}</label></td>
                <td><input class="form-control bg-dark text-white" id="settings-name-password" name="nameChangePassword" type="password" autocomplete="current-password" required></td>
            </tr>
            <tr><td colspan="2"><button class="btn btn-primary w-100" type="submit">{$LNG.op_name_change_title|escape:'html'}</button></td></tr>
        </tbody>
    </table>
</form>
{/if}
