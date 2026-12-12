// The header of every page: the dropdowns of the menu (and of the tabs of a club, an event, a
// tournament...), the user's menu and the login panel, and the drawer that holds the menu on a
// narrow screen. Plain javascript, loaded as it is - not compiled with the rest of js/.
(function()
{
	var open = null; // the .nav-more whose menu is open

	function setOpen(more, state)
	{
		var button = more.querySelector(':scope > button');
		var menu = more.querySelector(':scope > .menu');
		if (!button || !menu)
		{
			return;
		}
		button.setAttribute('aria-expanded', state ? 'true' : 'false');
		menu.hidden = !state;
		if (state)
		{
			// a menu that would run off the right edge of the window opens to the left
			menu.classList.remove('menu-flip');
			var r = menu.getBoundingClientRect();
			if (r.right > document.documentElement.clientWidth - 8)
			{
				menu.classList.add('menu-flip');
			}
			var input = menu.querySelector('input');
			if (input)
			{
				input.focus();
			}
		}
		open = state ? more : null;
	}

	document.addEventListener('click', function(e)
	{
		var button = e.target.closest('.nav-more > button');
		if (button)
		{
			var more = button.parentNode;
			var wasOpen = (open === more);
			if (open)
			{
				setOpen(open, false);
			}
			if (!wasOpen)
			{
				setOpen(more, true);
			}
			e.preventDefault();
			return;
		}
		if (open && !open.contains(e.target))
		{
			setOpen(open, false);
		}
	});

	var drawer = document.getElementById('drawer');
	var burger = document.querySelector('.burger');

	function setDrawer(state)
	{
		if (!drawer)
		{
			return;
		}
		if (state)
		{
			drawer.hidden = false;
			// the next frame, so that the panel slides in rather than appearing
			requestAnimationFrame(function() { drawer.classList.add('is-open'); });
			document.body.classList.add('is-locked');
			var panel = drawer.querySelector('.drawer-panel');
			if (panel)
			{
				panel.focus();
			}
		}
		else
		{
			drawer.classList.remove('is-open');
			document.body.classList.remove('is-locked');
			setTimeout(function() { drawer.hidden = true; }, 220);
		}
		if (burger)
		{
			burger.setAttribute('aria-expanded', state ? 'true' : 'false');
		}
	}

	if (burger)
	{
		burger.addEventListener('click', function() { setDrawer(true); });
	}
	if (drawer)
	{
		drawer.addEventListener('click', function(e)
		{
			if (e.target.closest('[data-close]'))
			{
				setDrawer(false);
			}
		});
	}

	// The row of the header holds the logo, the menu and the buttons only as long as the words of the
	// menu are short enough - which depends on the language, the font the browser ends up with and
	// whether the visitor is an administrator. When it does not hold them, the menu goes into the
	// drawer, as on a narrower screen, rather than squeezing the logo.
	var hd = document.querySelector('.hd');
	function fitHeader()
	{
		if (!hd)
		{
			return;
		}
		var row = hd.querySelector('.wrap');
		var brand = hd.querySelector('.brand');
		function overflows()
		{
			return row.scrollWidth > row.clientWidth + 1 || (brand && brand.scrollWidth > brand.clientWidth + 1);
		}
		// First the search and the Play button lose their words; only if that is not enough does
		// the menu go.
		hd.classList.remove('is-snug', 'is-tight');
		if (overflows())
		{
			hd.classList.add('is-snug');
			if (overflows())
			{
				hd.classList.add('is-tight');
			}
		}
	}
	fitHeader();
	window.addEventListener('resize', fitHeader);
	window.addEventListener('load', fitHeader);
	if (document.fonts && document.fonts.ready)
	{
		document.fonts.ready.then(fitHeader);
	}

	document.addEventListener('keydown', function(e)
	{
		if (e.key != 'Escape')
		{
			return;
		}
		if (open)
		{
			var button = open.querySelector(':scope > button');
			setOpen(open, false);
			if (button)
			{
				button.focus();
			}
		}
		else if (drawer && !drawer.hidden)
		{
			setDrawer(false);
		}
	});
})();

// The search of the header: Ctrl+K (or Cmd+K), "/" or the button open a dialog; what is typed in it
// goes to api/control/search.php, and the players, clubs, tournaments, leagues and series it returns
// are listed under it. The arrows choose, Enter opens, Escape closes.
(function()
{
	var dlg = document.getElementById('search');
	if (!dlg)
	{
		return;
	}
	var input = dlg.querySelector('input');
	var list = dlg.querySelector('.search-results');
	var words = {};
	try
	{
		words = JSON.parse(dlg.getAttribute('data-words')) || {};
	}
	catch (e)
	{
	}
	var ORDER = ['player', 'club', 'tournament', 'league', 'series'];
	var opener = null;  // what had the focus before the dialog opened
	var timer = null;
	var request = 0;    // the number of the latest request; the answers to older ones are dropped
	var items = [];     // the links in the list, in order
	var current = -1;

	// The names come from the database as html - "&amp;" and the like - and go into the list as text.
	var decoder = document.createElement('textarea');
	function decode(html)
	{
		decoder.innerHTML = html == null ? '' : html;
		return decoder.value;
	}

	function initials(name)
	{
		var w = name.split(/[\s\-_.]+/).filter(function(s) { return s.length > 0; });
		var r = w.length >= 2 ? w[0].charAt(0) + w[1].charAt(0) : name.substr(0, 2);
		return r.toUpperCase();
	}

	function el(tag, cls, text)
	{
		var e = document.createElement(tag);
		if (cls)
		{
			e.className = cls;
		}
		if (text != null)
		{
			e.textContent = text;
		}
		return e;
	}

	function select(i)
	{
		if (current >= 0 && items[current])
		{
			items[current].setAttribute('aria-selected', 'false');
		}
		current = i;
		if (current >= 0 && items[current])
		{
			items[current].setAttribute('aria-selected', 'true');
			input.setAttribute('aria-activedescendant', items[current].id);
			items[current].scrollIntoView({ block: 'nearest' });
		}
		else
		{
			input.removeAttribute('aria-activedescendant');
		}
	}

	function message(text)
	{
		list.innerHTML = '';
		items = [];
		current = -1;
		input.setAttribute('aria-expanded', 'false');
		if (text)
		{
			list.appendChild(el('li', 'search-empty', text));
		}
	}

	function show(results)
	{
		list.innerHTML = '';
		items = [];
		current = -1;
		if (!results || results.length == 0)
		{
			message(words.none);
			return;
		}
		ORDER.forEach(function(type)
		{
			var group = results.filter(function(r) { return r.type == type; });
			if (group.length == 0)
			{
				return;
			}
			list.appendChild(el('li', 'search-group', words[type] || type)).setAttribute('role', 'presentation');
			group.forEach(function(r)
			{
				var name = decode(r.name);
				var li = el('li');
				li.setAttribute('role', 'presentation');
				var a = el('a');
				a.href = r.url;
				a.id = 'search-r' + items.length;
				a.setAttribute('role', 'option');
				a.setAttribute('aria-selected', 'false');
				var pic = el('span', 'search-pic' + (type == 'player' ? ' round' : ''));
				if (r.pic)
				{
					var img = el('img');
					img.src = r.pic;
					img.alt = '';
					img.loading = 'lazy';
					pic.appendChild(img);
				}
				else
				{
					pic.textContent = initials(name);
					pic.classList.add('is-empty');
				}
				a.appendChild(pic);
				var txt = el('span', 'search-txt');
				txt.appendChild(el('span', 'search-name', name));
				if (r.sub)
				{
					txt.appendChild(el('span', 's', decode(r.sub)));
				}
				a.appendChild(txt);
				li.appendChild(a);
				list.appendChild(li);
				items.push(a);
			});
		});
		input.setAttribute('aria-expanded', 'true');
		select(0);
	}

	function search()
	{
		var term = input.value.trim();
		if (term.length < 2)
		{
			message(term.length == 0 ? '' : words['short']);
			return;
		}
		var n = ++request;
		dlg.classList.add('is-busy');
		fetch('api/control/search.php?term=' + encodeURIComponent(term), { credentials: 'same-origin' })
			.then(function(r) { return r.json(); })
			.then(function(data)
			{
				if (n != request)
				{
					return;
				}
				dlg.classList.remove('is-busy');
				if (data.error)
				{
					message(words.error);
					return;
				}
				show(data.results);
			})
			.catch(function()
			{
				if (n == request)
				{
					dlg.classList.remove('is-busy');
					message(words.error);
				}
			});
	}

	function setSearch(state)
	{
		if (state)
		{
			if (!dlg.hidden)
			{
				return;
			}
			opener = document.activeElement;
			dlg.hidden = false;
			document.body.classList.add('is-locked');
			input.focus();
			input.select();
		}
		else
		{
			dlg.hidden = true;
			document.body.classList.remove('is-locked');
			if (opener && opener.focus)
			{
				opener.focus();
			}
		}
	}

	document.addEventListener('click', function(e)
	{
		if (e.target.closest('[data-open-search]'))
		{
			e.preventDefault();
			setSearch(true);
		}
	});
	dlg.addEventListener('click', function(e)
	{
		if (e.target.closest('[data-close]'))
		{
			setSearch(false);
		}
	});
	dlg.addEventListener('mousemove', function(e)
	{
		var a = e.target.closest('.search-results a');
		if (a)
		{
			var i = items.indexOf(a);
			if (i >= 0 && i != current)
			{
				select(i);
			}
		}
	});

	input.addEventListener('input', function()
	{
		clearTimeout(timer);
		timer = setTimeout(search, 180);
	});

	input.addEventListener('keydown', function(e)
	{
		if (e.key == 'ArrowDown' || e.key == 'ArrowUp')
		{
			if (items.length > 0)
			{
				var step = e.key == 'ArrowDown' ? 1 : -1;
				select((current + step + items.length) % items.length);
			}
			e.preventDefault();
		}
		else if (e.key == 'Enter')
		{
			if (current >= 0 && items[current])
			{
				window.location.href = items[current].href;
			}
			e.preventDefault();
		}
		else if (e.key == 'Tab')
		{
			// the focus stays in the dialog
			e.preventDefault();
		}
	});

	document.addEventListener('keydown', function(e)
	{
		if (!dlg.hidden)
		{
			if (e.key == 'Escape')
			{
				e.preventDefault();
				e.stopPropagation();
				setSearch(false);
			}
			return;
		}
		var t = e.target;
		var typing = t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName));
		// By the key on the keyboard rather than by the letter it types: with a Russian or a
		// Ukrainian layout on, K types "л" and the slash key types ".".
		var isK = e.code == 'KeyK' || e.key == 'k' || e.key == 'K';
		var isSlash = e.key == '/' || ((e.code == 'Slash' || e.code == 'NumpadDivide') && !e.shiftKey);
		if (isK && (e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey)
		{
			e.preventDefault();
			setSearch(true);
		}
		else if (isSlash && !typing && !e.ctrlKey && !e.metaKey && !e.altKey && !document.querySelector('.ui-dialog:not([style*="display: none"])'))
		{
			e.preventDefault();
			setSearch(true);
		}
	}, true);
})();

// A list opened on the page of a player found with the search above it (?page=-<user id>, see
// mr.gotoFind): the row of that player is marked, and here the window is scrolled to it - the page
// it is on may be long, and the row far below the top.
(function()
{
	var m = /[?&]page=-(\d+)(&|$)/.exec(location.search);
	if (!m)
	{
		return;
	}
	var id = m[1];
	var link = new RegExp('(user_id=|user_[a-z_]+\\.php\\?id=)' + id + '(\\D|$)');
	function findRow()
	{
		var main = document.getElementById('main') || document.body;
		var row = main.querySelector('tr.me, tr.hlt');
		if (row)
		{
			return row;
		}
		var links = main.querySelectorAll('a[href]');
		for (var i = 0; i < links.length; ++i)
		{
			if (link.test(links[i].getAttribute('href')))
			{
				row = links[i].closest('tr:not(.th):not(.th-short):not(.th-long)');
				// A table inside a cell: the row of the outer table is the one to show.
				while (row && row.parentNode && row.parentNode.closest && row.parentNode.closest('td'))
				{
					var outer = row.parentNode.closest('td').closest('tr');
					if (!outer)
					{
						break;
					}
					row = outer;
				}
				if (row)
				{
					return row;
				}
			}
		}
		return null;
	}
	var scrolled = false;
	function show()
	{
		var row = findRow();
		if (row)
		{
			row.scrollIntoView({ block: 'center' });
			scrolled = true;
		}
	}
	if (document.readyState == 'loading')
	{
		document.addEventListener('DOMContentLoaded', show);
	}
	else
	{
		show();
	}
	// The pictures above the row change its place while they load: once they are in, again.
	window.addEventListener('load', function() { if (scrolled) { show(); } });
})();

// The menus of the actions of a row (card_row_menu() in include/cards.php): one open at a time,
// closed by a click anywhere else and by Escape.
(function()
{
	function closeAll(except)
	{
		var open = document.querySelectorAll('details.row-menu[open]');
		for (var i = 0; i < open.length; ++i)
		{
			if (open[i] !== except)
			{
				open[i].open = false;
			}
		}
	}
	document.addEventListener('click', function(e)
	{
		var menu = e.target.closest ? e.target.closest('details.row-menu') : null;
		closeAll(menu);
	});
	document.addEventListener('keydown', function(e)
	{
		if (e.key == 'Escape')
		{
			closeAll(null);
		}
	});

	// An open menu is placed against the window rather than inside its row. The sheets and the
	// tables a row stands in clip what sticks out of them (their corners are rounded), so a menu
	// of the first column, or of the last row, was cut off and could not be seen. It goes under
	// its button, its right edge at the button's, unless that leaves the window: then from the
	// button's left edge. Above the button where it fits there and not below. Where it fits
	// neither - the menu of a club is long - it is moved up the window until it is in it whole,
	// over its own button; only a menu taller than the window is cut to it and scrolled inside.
	//
	// The top of the window is the bottom of the header of the site, which stays there as the page
	// scrolls and stands over the menu: a menu reaching higher went under it.
	function place(menu)
	{
		var list = menu.querySelector('.rm-list');
		if (!list)
		{
			return;
		}
		var r = menu.querySelector('summary').getBoundingClientRect();
		list.style.position = 'fixed';
		list.style.right = 'auto';
		list.style.left = '0px';
		list.style.top = '0px';
		list.style.maxHeight = 'none';
		list.style.overflowY = 'auto';
		var w = list.offsetWidth, h = list.offsetHeight;
		var left = r.right - w;
		if (left < 8)
		{
			left = Math.min(r.left, window.innerWidth - w - 8);
		}
		var header = document.querySelector('header.hd');
		var ceiling = (header ? Math.max(0, header.getBoundingClientRect().bottom) : 0) + 8;
		var floor = window.innerHeight - 8;
		var top;
		if (h <= floor - (r.bottom + 6))
		{
			top = r.bottom + 6;
		}
		else if (h <= (r.top - 6) - ceiling)
		{
			top = r.top - 6 - h;
		}
		else
		{
			if (h > floor - ceiling)
			{
				h = Math.max(floor - ceiling, 120);
				list.style.maxHeight = h + 'px';
			}
			top = Math.max(ceiling, floor - h);
		}
		left = Math.max(8, left);
		list.style.left = left + 'px';
		list.style.top = top + 'px';
		// Where it stands against its button: it keeps that place as the page scrolls.
		list.dataset.dx = left - r.left;
		list.dataset.dy = top - r.top;
	}
	document.addEventListener('toggle', function(e)
	{
		var menu = e.target;
		if (menu.matches && menu.matches('details.row-menu') && !menu.classList.contains('eh-menu') && menu.open)
		{
			place(menu);
		}
	}, true);
	// An open menu goes with the page as it scrolls, where it was put beside its button, and stays
	// open - also when the button leaves the window: a long menu is read by scrolling. Scrolling the
	// menu itself does nothing to it. A window that changes its size places it again. The menu "≡"
	// of the band is not placed, and keeps its own place.
	window.addEventListener('scroll', function(e)
	{
		if (e.target && e.target.closest && e.target.closest('.rm-list'))
		{
			return;
		}
		var open = document.querySelectorAll('details.row-menu[open]:not(.eh-menu)');
		for (var i = 0; i < open.length; ++i)
		{
			var list = open[i].querySelector('.rm-list');
			if (list && list.dataset.dy)
			{
				var r = open[i].querySelector('summary').getBoundingClientRect();
				list.style.left = (r.left + parseFloat(list.dataset.dx)) + 'px';
				list.style.top = (r.top + parseFloat(list.dataset.dy)) + 'px';
			}
		}
	}, true);
	window.addEventListener('resize', function()
	{
		var open = document.querySelectorAll('details.row-menu[open]:not(.eh-menu)');
		for (var i = 0; i < open.length; ++i)
		{
			place(open[i]);
		}
	});
})();

// The list a select opens, rounded like the rest of the site - see select.picker in site.css. The
// list of the browser itself is out of reach of any style; appearance: base-select hands it to the
// page, but a select drawn that way is as wide as the choice it shows rather than as its widest one,
// so a list in a toolbar would change its width, and push what is beside it, every time something
// else is chosen in it. So each select is measured as it is first, and if base-select makes it
// narrower it keeps the width it had. One that cannot be measured - not shown at the moment - is
// left as it was, with the list of the browser. Where base-select is not known (Firefox, Safari
// for now) nothing happens at all.
(function()
{
	if (!window.CSS || !CSS.supports || !CSS.supports('appearance', 'base-select') || !window.MutationObserver)
	{
		return;
	}

	// All of them at once, reading every width before changing anything and then every width after,
	// so that the page is laid out twice for a whole table of lists rather than twice for each.
	function fit(selects)
	{
		var list = [];
		var i;
		for (i = 0; i < selects.length; ++i)
		{
			var s = selects[i];
			if (s.multiple || s.size > 1 || list.indexOf(s) >= 0 || !s.closest('.site-look, .ui-dialog, body.game-full'))
			{
				continue;
			}
			// measured again from the start: its choices may have changed since
			s.classList.remove('picker');
			if (s.dataset.pickerWidth)
			{
				s.style.minWidth = '';
				delete s.dataset.pickerWidth;
			}
			list.push(s);
		}

		var before = [];
		for (i = 0; i < list.length; ++i)
		{
			before.push(list[i].getBoundingClientRect().width);
		}
		for (i = 0; i < list.length; ++i)
		{
			if (before[i] > 0)
			{
				list[i].classList.add('picker');
			}
		}
		var after = [];
		for (i = 0; i < list.length; ++i)
		{
			after.push(before[i] > 0 ? list[i].getBoundingClientRect().width : 0);
		}
		for (i = 0; i < list.length; ++i)
		{
			if (before[i] > 0 && after[i] < before[i] - 0.5)
			{
				list[i].style.minWidth = before[i] + 'px';
				list[i].dataset.pickerWidth = '1';
			}
		}
	}

	function collect(root, into)
	{
		if (root.tagName == 'SELECT')
		{
			into.push(root);
		}
		else if (root.querySelectorAll)
		{
			var selects = root.querySelectorAll('select');
			for (var i = 0; i < selects.length; ++i)
			{
				into.push(selects[i]);
			}
		}
	}

	// Lists come and go all the time - the game draws its rows again at every step, a dialog brings
	// its own - and a list given new choices is measured again.
	new MutationObserver(function(changes)
	{
		var selects = [];
		for (var i = 0; i < changes.length; ++i)
		{
			var change = changes[i];
			var select = change.target.closest ? change.target.closest('select') : null;
			if (select)
			{
				selects.push(select);
				continue;
			}
			for (var j = 0; j < change.addedNodes.length; ++j)
			{
				if (change.addedNodes[j].nodeType == 1)
				{
					collect(change.addedNodes[j], selects);
				}
			}
		}
		if (selects.length > 0)
		{
			fit(selects);
		}
	}).observe(document.documentElement, { childList: true, subtree: true });

	function fitPage()
	{
		var selects = [];
		collect(document, selects);
		fit(selects);
	}
	if (document.readyState == 'loading')
	{
		document.addEventListener('DOMContentLoaded', fitPage);
	}
	else
	{
		fitPage();
	}
})();
