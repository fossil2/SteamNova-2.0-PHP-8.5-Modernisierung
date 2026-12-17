{include file="ins_header.tpl"}
<tr>
	<td class="left">
		<h2>{$LNG.step4_head}</h2>
		<p>{$LNG.step4_desc}</p>
		<form action="index.php?mode=install&step=8" method="post"> 
		<input type="hidden" name="post" value="1">
        <input type="hidden" name="csrfToken" value="{$csrfToken|escape:'html'}">
		<table class="req">
			<tr>
				<td class="transparent left"><p>{$LNG.step4_admin_name}</p><p class="desc">{$LNG.step4_admin_name_desc}</p></td>
				<td class="transparent"><input type="text" name="username" value="{$name|default:''|escape:'htmlall'}" size="30"></td>
			</tr>
			<tr>
				<td class="transparent left"><p>{$LNG.step4_admin_pass}</p><p class="desc">{$LNG.step4_admin_pass_desc}</p></td>
				<td class="transparent"><input type="password" id="install-password" name="password" value="" autocomplete="new-password" size="30" data-password-reveal required>
                <small>15–128</small></td>
			</tr>
			<tr><td class="transparent left">{$LNG.step4_admin_pass} (2x)</td><td class="transparent"><input type="password" id="install-password-repeat" name="password2" autocomplete="new-password" size="30" data-password-confirm="install-password" data-password-reveal required></td></tr>
			<tr>
				<td class="transparent left"><p>{$LNG.step4_admin_mail}</p></td>
				<td class="transparent"><input type="text" name="email" value="{$mail|default:''|escape:'htmlall'}" size="30"></td>
			</tr>
			<tr class="noborder">
				<td colspan="2" class="transparent"><input type="submit" name="next" value="{$LNG.continue}"></td>
			</tr>
		</table>
		</form>
	</td>
</tr>
<script src="../scripts/base/password-feedback.js?v=2d1" defer></script>
{include file="ins_footer.tpl"}