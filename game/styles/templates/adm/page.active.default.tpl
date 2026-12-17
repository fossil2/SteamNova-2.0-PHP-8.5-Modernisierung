{block name="content"}



<table class="table table-dark table-striped table-sm fs-12 w-50 my-5 mx-auto">
<tr>
	<th colspan="7">{$LNG.ap_nicht_aktivierte_user}</th>
</tr>
<tr>
	<td>{$LNG.ap_id}</td>
	<td>{$LNG.ap_username}</td>
	<td>{$LNG.ap_datum}</td>
	<td>{$LNG.ap_email}</td>
	<td>{$LNG.ap_ip}</td>
	<td>{$LNG.ap_status}</td>
	<td>{$LNG.ap_del}</td>
</tr>
{foreach name=User item=User from=$Users}
<tr>
	<td>{$User.id}</td>
	<td>{$User.name|escape:'html'}</td>
	<td><nobr>{$User.date}</nobr></td>
	<td>{$User.email|escape:'html'}</td>
	<td>{$User.ip|escape:'html'}</td>
	<td>—</td>
	<td>
		<form action="admin.php?page=active&amp;mode=delete" method="post"><input type="hidden" name="csrfToken" value="{$activeCsrf|escape:'html'}"><input type="hidden" name="id" value="{$User.id|escape:'html'}"><button type="submit">{$LNG.ap_del}</button></form>
	</td>
</tr>
{/foreach}
<tr><td colspan="8">{$LNG.ap_insgesamt} {count($Users)} {$LNG.ap_nicht_aktivierte}</td></tr>
</table>

{/block}
