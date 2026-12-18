{if $accountDeletionAllowed}
<form action="game.php?page=settings" method="post">
    <input type="hidden" name="mode" value="accountDeletion">
    <input type="hidden" name="csrfToken" value="{$accountDeletionCsrf|escape:'html'}">
    <input type="hidden" name="deleteAction" value="{if $accountDeletionPending}cancel{else}request{/if}">
    <table class="table table-dark table-gow table-sm fs-12">
        <tbody>
            <tr>
                <th class="text-center" colspan="2">{$LNG.op_dlte_account|escape:'html'}</th>
            </tr>
            <tr>
                <td colspan="2">
                    {$accountDeletionInfo|escape:'html'}
                    <div class="small mt-1">{$LNG.op_account_delete_signout|escape:'html'}</div>
                </td>
            </tr>
            <tr>
                <td><label for="settings-delete-password">{$LNG.op_old_pass|escape:'html'}</label></td>
                <td>
                    <input class="form-control bg-dark text-white py-0 my-0 text-center" id="settings-delete-password" name="deletePassword" type="password" autocomplete="current-password" required>
                </td>
            </tr>
            <tr>
                <td colspan="2">
                    {if $accountDeletionPending}
                        <button class="btn btn-primary w-100" type="submit">{$LNG.op_account_delete_cancel|escape:'html'}</button>
                    {else}
                        <button class="btn btn-danger w-100" type="submit">{$LNG.op_account_delete_request|escape:'html'}</button>
                    {/if}
                </td>
            </tr>
        </tbody>
    </table>
</form>
{/if}
