{block name="content"}

<form action="?page=accounts&amp;mode=passwordSend" method="post" autocomplete="off">
    <input type="hidden" name="csrfToken" value="{$adminPasswordCsrf|escape:'html'}">
    <table class="table table-dark table-striped table-sm fs-12 w-50 my-5 mx-auto">
        <tr><td colspan="2"><a href="?page=accounts"><img src="./styles/resource/images/admin/arrowright.png" width="16" height="10" alt=""> {$LNG.ad_back_to_menu|escape:'html'}</a></td></tr>
        <tr><th colspan="2">{$LNG.ad_password_change_title|escape:'html'}</th></tr>
        <tr><td colspan="2">{$LNG.ad_password_change_note|escape:'html'}</td></tr>
        <tr>
            <td><label for="admin-password-id">{$LNG.input_id_user|escape:'html'}</label></td>
            <td><input id="admin-password-id" name="id" type="number" min="1" required></td>
        </tr>
        <tr>
            <td><label for="admin-password-new">{$LNG.ad_personal_pass|escape:'html'}</label></td>
            <td><input id="admin-password-new" name="adminNewPassword" type="password" autocomplete="new-password" required></td>
        </tr>
        <tr>
            <td><label for="admin-password-repeat">{$LNG.ad_password_change_repeat|escape:'html'}</label></td>
            <td><input id="admin-password-repeat" name="adminRepeatPassword" type="password" autocomplete="new-password" required></td>
        </tr>
        <tr>
            <td><label for="admin-password-current">{$LNG.ad_email_change_password|escape:'html'}</label></td>
            <td><input id="admin-password-current" name="adminPassword" type="password" autocomplete="current-password" required></td>
        </tr>
        <tr><td colspan="2"><button class="btn btn-warning w-100" type="submit">{$LNG.ad_password_change_title|escape:'html'}</button></td></tr>
    </table>
</form>

<form action="?page=accounts&amp;mode=nameSend" method="post" autocomplete="off">
    <input type="hidden" name="csrfToken" value="{$adminNameCsrf|escape:'html'}">
    <table class="table table-dark table-striped table-sm fs-12 w-50 my-5 mx-auto">
        <tr><th colspan="2">{$LNG.ad_name_change_title|escape:'html'}</th></tr>
        <tr><td colspan="2">{$LNG.ad_name_change_note|escape:'html'}</td></tr>
        <tr>
            <td><label for="admin-name-id">{$LNG.input_id_user|escape:'html'}</label></td>
            <td><input id="admin-name-id" name="id" type="number" min="1" required></td>
        </tr>
        <tr>
            <td><label for="admin-new-name">{$LNG.ad_personal_name|escape:'html'}</label></td>
            <td><input id="admin-new-name" name="adminNewUsername" type="text" maxlength="32" required></td>
        </tr>
        <tr>
            <td><label for="admin-name-password">{$LNG.ad_email_change_password|escape:'html'}</label></td>
            <td><input id="admin-name-password" name="adminNamePassword" type="password" autocomplete="current-password" required></td>
        </tr>
        <tr><td colspan="2"><button class="btn btn-warning w-100" type="submit">{$LNG.ad_name_change_title|escape:'html'}</button></td></tr>
    </table>
</form>

<form action="?page=accounts&amp;mode=emailSend" method="post" autocomplete="off">
    <input type="hidden" name="csrfToken" value="{$adminEmailCsrf|escape:'html'}">
    <table class="table table-dark table-striped table-sm fs-12 w-50 my-5 mx-auto">
        <tr><th colspan="2">{$LNG.ad_email_change_title|escape:'html'}</th></tr>
        <tr><td colspan="2">{$LNG.ad_email_change_note|escape:'html'}</td></tr>
        <tr>
            <td><label for="admin-email-id">{$LNG.input_id_user|escape:'html'}</label></td>
            <td><input id="admin-email-id" name="id" type="number" min="1" required></td>
        </tr>
        <tr>
            <td><label for="admin-email-address">{$LNG.ad_personal_email|escape:'html'}</label></td>
            <td><input id="admin-email-address" name="adminEmailAddress" type="email" maxlength="64" required></td>
        </tr>
        <tr>
            <td><label for="admin-email-password">{$LNG.ad_email_change_password|escape:'html'}</label></td>
            <td><input id="admin-email-password" name="adminEmailPassword" type="password" autocomplete="current-password" required></td>
        </tr>
        <tr><td colspan="2"><button class="btn btn-warning w-100" type="submit">{$LNG.ad_email_change_title|escape:'html'}</button></td></tr>
    </table>
</form>

{/block}
