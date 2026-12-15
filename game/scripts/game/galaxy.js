function doit(missionID, planetID) {
	$.getJSON("game.php?page=fleetAjax&ajax=1&mission="+missionID+"&planetID="+planetID, function(data)
	{
		$('#slots').text(data.slots);
		if(typeof data.ships !== "undefined")
		{
			$.each(data.ships, function(elementID, value) {
				$('#elementID'+elementID).text(number_format(value));
			});
		}

		var statustable	= $('#fleetstatusrow');
		var messages	= statustable.find("~tr");
		if(messages.length == MaxFleetSetting) {
			messages.filter(':last').remove();
		}
		var element		= $('<td />').attr('colspan', 8).attr('class', data.code == 600 ? "text-success text-center" : "text-danger text-center").text(data.mess).wrap('<tr />').parent();
		statustable.removeAttr('style').after(element);
	});
}

/* function galaxy_submit(value) {
	$('#auto').attr('name', value);
	$('#galaxy_form').submit();
} */
function galaxy_submit(value) {
    document.getElementById('auto').name = value;
    document.getElementById('galaxy_form').submit();
}

// on keyboard click <> change page
/* $(document).on('keydown', function(event) {
    if (event.key === 'ArrowRight') {
        galaxy_submit('systemRight');
    } else if (event.key === 'ArrowLeft') {
        galaxy_submit('systemLeft');
    }
}); */
document.addEventListener('DOMContentLoaded', () => {
	// ==========================================
	// 1. SELEKTOREN (Caching)
	// ==========================================
	const btnRight = document.querySelector('input[name="systemRight"]');
	const btnLeft = document.querySelector('input[name="systemLeft"]');
	// ==========================================
	// 2. EVENT LISTENER (Pfeiltasten)
	// ==========================================
	if (btnRight || btnLeft) {
		document.addEventListener('keydown', (event) => {
			// Ignorieren, wenn der Nutzer gerade in einem Textfeld schreibt
			if (['INPUT', 'TEXTAREA'].includes(document.activeElement.tagName) || document.activeElement.isContentEditable) {
				return;
			}
			if (event.key === 'ArrowRight') {
				btnRight?.click();
			} else if (event.key === 'ArrowLeft') {
				btnLeft?.click();
			}
		});
	}
});