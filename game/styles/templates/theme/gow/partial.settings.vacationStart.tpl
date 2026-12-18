<form action="game.php?page=settings" method="post">
    <input type="hidden" name="mode" value="vacationChange">
    <input type="hidden" name="csrfToken" value="{$vacationChangeCsrf|escape:'html'}">
    <input type="hidden" name="vacationAction" value="start">
    <table class="table table-dark table-gow table-sm fs-12">
        <tbody>
            <tr><th colspan="2" class="text-center">{$LNG.op_account_vacation|escape:'html'}</th></tr>
            <tr><td colspan="2">{$LNG.op_vacation_change_note|escape:'html'}</td></tr>
            <tr><td colspan="2"><button class="btn btn-primary w-100" type="submit">{$LNG.op_activate_vacation_mode|escape:'html'}</button></td></tr>
        </tbody>
    </table>
</form>
