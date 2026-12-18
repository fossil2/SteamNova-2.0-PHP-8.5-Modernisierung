{block name="title" prepend}{$LNG.lm_options}{/block}
{block name="content"}
<form action="game.php?page=settings&amp;mode=send" method="post">
<input type="hidden" name="csrfToken" value="{$settingsCsrf|escape:'html'}">
	<table class="table519">
		<tr>
			<th colspan="2">{$LNG.op_vacation_mode_active_message} {$vacationUntil}</th>
		</tr>
		<tr>
			<td>{$LNG.op_end_vacation_mode}</td>
			<td><input name="vacation" type="checkbox" value="1" {if !$canVacationDisbaled}disabled{/if}></td>
		</tr>
		<tr>
			<td colspan="2"><input type="submit" value="{$LNG.op_save_changes}"></td>
		</tr>
	</table>
</form>
{include file="partial.settings.emailChange.tpl"}
{include file="partial.settings.accountDeletion.tpl"}
{/block}