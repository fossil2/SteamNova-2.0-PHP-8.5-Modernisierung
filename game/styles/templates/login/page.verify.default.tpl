{block name="title" prepend}{$verifyTitle|escape:'html'}{/block}
{block name="content"}
<div class="u700-card">
    <h2>{$verifyTitle|escape:'html'}</h2>
    <p>{$verifyHint|escape:'html'}</p>
    <form method="post" action="index.php?page=verify&amp;mode=confirm&amp;uni={$UNI|escape:'html'}">
        <input type="hidden" name="csrfToken" value="{$verifyCsrf|escape:'html'}">
        <label for="code">Code</label>
        <input class="u700-input" type="text" id="code" name="code" autocomplete="one-time-code" minlength="64" maxlength="64" required>
        <button class="u700-btn" type="submit">{$verifyTitle|escape:'html'}</button>
    </form>
</div>
{/block}
