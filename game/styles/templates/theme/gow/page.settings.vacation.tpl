{block name="title" prepend}{$LNG.lm_options}{/block}
{block name="content"}
<form action="game.php?page=settings" method="post">
    <input type="hidden" name="mode" value="vacationChange">
    <input type="hidden" name="csrfToken" value="{$vacationChangeCsrf|escape:'html'}">
    <input type="hidden" name="vacationAction" value="end">
    <table class="table table-dark table-gow table-sm fs-12">
        <tbody>
            <tr><th colspan="2">{$LNG.op_vacation_mode_active_message|escape:'html'} {$vacationUntil|escape:'html'}</th></tr>
            {if !$canEndVacation}
                <tr><td colspan="2">{$LNG.op_vacation_change_early|escape:'html'}</td></tr>
            {/if}
            <tr><td colspan="2"><button class="btn btn-primary w-100" type="submit" {if !$canEndVacation}disabled{/if}>{$LNG.op_end_vacation_mode|escape:'html'}</button></td></tr>
        </tbody>
    </table>
</form>
{include file="partial.settings.emailChange.tpl"}
{include file="partial.settings.accountDeletion.tpl"}
{/block}
