{block name="content"}
<div class="row w-100 my-5 mx-auto">
    <div class="col-md-6">
        <form action="?page=banned&amp;mode=userDetail" method="post">
            <input type="hidden" name="csrfToken" value="{$banDetailCsrf|escape:'html'}">
            <table class="table table-dark table-striped table-sm fs-12">
                <tr><th>{$LNG.bo_ban_player|escape:'html'}</th></tr>
                <tr><td>
                    <label for="filter-players">{$LNG.bo_secure_filter|escape:'html'}</label>
                    <input type="search" id="filter-players" class="form-control" data-ban-filter="list-players">
                    <select id="list-players" name="target_id" class="form-select" size="15" required>
                        {foreach $players as $player}
                            <option value="{$player.id|escape:'html'}">{$player.username|escape:'html'} (ID: {$player.id|escape:'html'}){if $player.bana} ({$LNG.bo_secure_active|escape:'html'}){/if}</option>
                        {/foreach}
                    </select>
                </td></tr>
                <tr><td>
                    <a href="?page=banned&amp;order=username">{$LNG.bo_order_username|escape:'html'}</a>
                    <a href="?page=banned&amp;order=id">{$LNG.bo_order_id|escape:'html'}</a>
                    <a href="?page=banned&amp;view=banned">{$LNG.bo_order_banned|escape:'html'}</a>
                </td></tr>
                <tr><td>{$LNG.bo_total_users|escape:'html'} {$usercount}</td></tr>
                <tr><td><button class="btn btn-warning" type="submit">{$LNG.bo_secure_detail|escape:'html'}</button></td></tr>
            </table>
        </form>
    </div>
    <div class="col-md-6">
        <form action="?page=banned&amp;mode=unbanUser" method="post" autocomplete="off">
            <input type="hidden" name="csrfToken" value="{$unbanCsrf|escape:'html'}">
            <table class="table table-dark table-striped table-sm fs-12">
                <tr><th>{$LNG.bo_unban_player|escape:'html'}</th></tr>
                <tr><td>
                    <label for="filter-bannedPlayers">{$LNG.bo_secure_filter|escape:'html'}</label>
                    <input type="search" id="filter-bannedPlayers" class="form-control" data-ban-filter="list-bannedPlayers">
                    <select id="list-bannedPlayers" name="target_id" class="form-select" size="15" required>
                        {foreach $bannedPlayers as $player}
                            <option value="{$player.id|escape:'html'}">{$player.username|escape:'html'} (ID: {$player.id|escape:'html'})</option>
                        {/foreach}
                    </select>
                </td></tr>
                <tr><td>
                    <label for="unban-password">{$LNG.ad_email_change_password|escape:'html'}</label>
                    <input id="unban-password" name="adminPassword" type="password" autocomplete="current-password" required>
                </td></tr>
                <tr><td>{$LNG.bo_total_banneds|escape:'html'} {$bancount}</td></tr>
                <tr><td><button type="submit" class="btn btn-warning">{$LNG.bo_unban|escape:'html'}</button></td></tr>
            </table>
        </form>
    </div>
</div>
{literal}
<script>
document.querySelectorAll('[data-ban-filter]').forEach(function (input) {
    input.addEventListener('input', function () {
        const list = document.getElementById(input.dataset.banFilter);
        const query = input.value.toLocaleLowerCase();
        Array.from(list.options).forEach(function (option) {
            option.hidden = !option.textContent.toLocaleLowerCase().includes(query);
            if (option.hidden) option.selected = false;
        });
    });
});
</script>
{/literal}
{/block}
