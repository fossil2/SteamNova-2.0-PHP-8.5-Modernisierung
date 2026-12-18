{block name="content"}

<form action="?page=accounts&mode=personalSend" method="post" autocomplete="off">
<input type="hidden" name="csrfToken" value="{$accountCsrf|escape:'html'}">
<table class="table table-dark table-striped table-sm fs-12 w-50 my-5 mx-auto">
<tr>
<td colspan="3" align="left"><a href="?page=accounts">
<img src="./styles/resource/images/admin/arrowright.png" width="16" height="10"> {$LNG.ad_back_to_menu}</a></td>
</tr>
<tr>
	<th colspan="7">{$LNG.ad_personal_title}</th>
</tr>
<tr>
	<td>{$LNG.input_id_user}</td>
	<td><input name="id" type="text"></td>
</tr>

<tr>
	<td>{$LNG.ad_personal_pass}</td>
	<td><input name="password" type="password"  autocomplete="new-password"></td>
</tr>
<tr>
	<td>{$LNG.ad_personal_vacat}</td>
	<td>{html_options name=vacation options=$Selector}</td>
</tr>
<tr>
	<td>{$LNG.time_days}</td><td><input name="d" type="text" size="5" maxlength="5"></td>
</tr>
<tr>
	<td>{$LNG.time_hours}</td><td><input name="h" type="text" size="5" maxlength="10"></td>
</tr>
<tr>
	<td>{$LNG.time_minutes}</td><td><input name="m" type="text" size="5" maxlength="10"></td>
</tr>
<tr>
	<td>{$LNG.time_seconds}</td><td><input name="s" type="text" size="5" maxlength="10"></td>
</tr>
<tr>
	<td colspan="3"><input type="submit" value="{$LNG.button_submit}"></td>
</tr>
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
