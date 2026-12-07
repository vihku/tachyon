// pisuhand-login: the webmail has no login form of its own. When it would show one
// (no session, or the session was refused), go to ?PisuhandLogin, which logs in the
// person signed in to pisuhand.ee. A second try within 30 s shows a message instead of
// looping (e.g. the mail server is down).
(rl => {
	rl && addEventListener('rl-view-model', e => {
		if (!e.detail || 'Login' !== e.detail.viewModelTemplateID) {
			return;
		}
		const key = 'pisuhand-login-at', now = Date.now();
		let last = 0;
		try { last = +sessionStorage.getItem(key) || 0; } catch (err) { /* storage off */ }
		if (now - last > 30000) {
			try { sessionStorage.setItem(key, String(now)); } catch (err) { /* storage off */ }
			location.replace('./?PisuhandLogin');
			return;
		}
		const el = e.detail.viewModelDom || document.body;
		el.textContent = 'E-posti sisselogimine ei õnnestunud. Laadi leht mõne minuti pärast uuesti.';
		el.style.cssText += ';font:16px sans-serif;padding:3em;text-align:center';
	});
})(window.rl);
