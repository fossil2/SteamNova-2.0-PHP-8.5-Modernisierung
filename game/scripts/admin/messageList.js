function gotoPage(page) {
    $('#side').val(page);
    $('#form').attr('action', 'admin.php?page=messageList');
    $('#form').submit();
}

$(function() {
	
	$('.toggle').on('click', function(e) {
		e.preventDefault();
		var messageID = $(this).parent().parent().data('messageid');
		$('#contentID'+messageID).toggle();
		return false;
	});
});