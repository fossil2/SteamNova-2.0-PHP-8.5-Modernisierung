<form action="game.php?page=settings" method="post">
    <input type="hidden" name="mode" value="passwordChange">
    <input type="hidden" name="csrfToken" value="{$passwordChangeCsrf|escape:'html'}">
    <table class="table table-dark table-gow table-sm fs-12">
        <tbody>
            <tr><th colspan="2" class="text-center">{$LNG.op_password_change_title|escape:'html'}</th></tr>
            <tr><td colspan="2">{$LNG.op_password_change_note|escape:'html'}</td></tr>
            <tr>
                <td><label for="settings-current-password">{$LNG.op_old_pass|escape:'html'}</label></td>
                <td><input class="form-control bg-dark text-white" id="settings-current-password" name="password" type="password" autocomplete="current-password" data-password-reveal required></td>
            </tr>
            <tr>
                <td><label for="settings-new-password">{$LNG.op_new_pass|escape:'html'}</label></td>
                <td><input class="form-control bg-dark text-white" id="settings-new-password" name="newpassword" type="password" autocomplete="new-password" data-password-reveal required></td>
            </tr>
            <tr>
                <td><label for="settings-new-password-repeat">{$LNG.op_repeat_new_pass|escape:'html'}</label></td>
                <td><input class="form-control bg-dark text-white" id="settings-new-password-repeat" name="newpassword2" type="password" autocomplete="new-password" data-password-confirm="settings-new-password" data-password-reveal required></td>
            </tr>
            <tr><td colspan="2"><button class="btn btn-primary w-100" type="submit">{$LNG.op_password_change_title|escape:'html'}</button></td></tr>
        </tbody>
    </table>
</form>
