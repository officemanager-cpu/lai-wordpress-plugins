/* Site banners: show and hide on time (pages are cached), and remember closed ones in this browser. */
(function () {
	var banners = [].slice.call(document.querySelectorAll('.lai-banner'));
	function closed(key) {
		try { return !!localStorage.getItem('lai-banner-' + key); } catch (e) { return false; }
	}
	function update() {
		var now = Date.now() / 1000;
		banners.forEach(function (b) {
			var start = +b.dataset.start, end = +b.dataset.end;
			b.hidden = !!b.dataset.closed || now < start || (end > 0 && now >= end);
		});
	}
	banners.forEach(function (b) {
		var button = b.querySelector('.lai-banner-close');
		if (!button) { return; }
		if (closed(b.dataset.key)) { b.dataset.closed = '1'; }
		button.hidden = false;
		button.addEventListener('click', function () {
			b.dataset.closed = '1';
			try { localStorage.setItem('lai-banner-' + b.dataset.key, '1'); } catch (e) {}
			update();
		});
	});
	update();
	setInterval(update, 30000);
})();
