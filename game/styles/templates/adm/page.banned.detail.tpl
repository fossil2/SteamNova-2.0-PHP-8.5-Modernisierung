{block name="content"}
<form action="?page=banned&amp;mode=banUser" method="post" autocomplete="off">
    <input type="hidden" name="target_id" value="{$target_id|escape:'html'}">
    <input type="hidden" name="csrfToken" value="{$banCsrf|escape:'html'}">
    <table class="table table-dark table-striped table-sm fs-12 w-50 my-5 mx-auto">
        <tr><td colspan="2"><a href="?page=banned">{$LNG.bo_bbb_go_back|escape:'html'}</a></td></tr>
        <tr><th colspan="2">{$LNG.bo_secure_detail|escape:'html'}</th></tr>
        <tr><td>{$LNG.bo_username|escape:'html'}</td><td>{$name|escape:'html'} (ID: {$target_id|escape:'html'})</td></tr>
        {if $isBanned}
            <tr><td>{$LNG.bo_bbb_title_5|escape:'html'}</td><td>{$banUntil|escape:'html'}</td></tr>
        {/if}
        <tr><td colspan="2">{$LNG.bo_secure_duration|escape:'html'}</td></tr>
        <tr>
            <td><label for="ban-reason">{$LNG.bo_reason|escape:'html'}</label></td>
            <td><textarea name="ban_reason" id="ban-reason" maxlength="50" rows="3" required>{$reason|escape:'html'}</textarea></td>
        </tr>
        <tr><td><label for="permanent-ban">{$LNG.bo_permanent|escape:'html'}</label></td><td><input type="checkbox" id="permanent-ban" name="ban_permanently" value="1"></td></tr>
        <tr><td><label for="ban-days">{$LNG.time_days|escape:'html'}</label></td><td><input name="days" id="ban-days" type="number" min="0" max="3650" value="0" required></td></tr>
        <tr><td><label for="ban-hours">{$LNG.time_hours|escape:'html'}</label></td><td><input name="hour" id="ban-hours" type="number" min="0" max="23" value="0" required></td></tr>
        <tr><td><label for="ban-minutes">{$LNG.time_minutes|escape:'html'}</label></td><td><input name="mins" id="ban-minutes" type="number" min="0" max="59" value="0" required></td></tr>
        <tr><td><label for="ban-seconds">{$LNG.time_seconds|escape:'html'}</label></td><td><input name="secs" id="ban-seconds" type="number" min="0" max="59" value="0" required></td></tr>
        <tr><td><label for="ban-password">{$LNG.ad_email_change_password|escape:'html'}</label></td><td><input id="ban-password" name="adminPassword" type="password" autocomplete="current-password" required></td></tr>
        <tr><td colspan="2"><button type="submit" class="btn btn-warning w-100">{$LNG.bo_ban|escape:'html'}</button></td></tr>
    </table>
</form>
{/block}
