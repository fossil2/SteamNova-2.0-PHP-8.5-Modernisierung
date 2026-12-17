$(function() {
	$('#tabs').tabs();
});

function checkrename()
{
	var newname = $('#name').val();

		$.ajax({
		type: 'POST',
		url: 'game.php?page=overview&mode=rename&ajax=1',
        data: {name: newname, csrfToken: $('#planetCsrf').val()},
		dataType: 'json',
		success: function (data) {

			alert(data);

		}});
}

function checkcancel()
{
	var password = $('#password').val();

		$.ajax({
		type: 'POST',
		url: 'game.php?page=overview&mode=delete&ajax=1',
        data: {password: password, csrfToken: $('#planetCsrf').val()},
		dataType: 'json',
		success: function (data) {

			alert(data);

		}});


}
