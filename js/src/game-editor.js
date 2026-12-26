// The editor of a game that is written down - see game_edit.php. It changes the fields of the game and knows
// none of the rules of mafia: after every change the game is sent to the check op of api/ops/game.php, which
// says what is wrong with it and what follows from it (Game::editor_info() in include/game.php), and the game
// is saved by the change op only when nothing is wrong.
var gameEditor = new function()
{
	var _data = null; // what game_edit.php gave: gameId, game, regs, features, strings
	var _game = null; // the game as it is being edited
	var _s = null; // the strings
	var _info = null; // what the last check said follows from the game
	var _issues = []; // what the last check said is wrong
	var _checkTimer = null;
	var _checkSeq = 0; // the number of the last check asked: an answer to an older one is thrown away
	var _checking = false;
	var _dirty = false;

	function _esc(text)
	{
		return $('<div>').text(isSet(text) && text != null ? '' + text : '').html();
	}

	function _has(letter)
	{
		return isSet(_game.features) && _game.features.indexOf(letter) >= 0;
	}

	function _role(p)
	{
		return isSet(p.role) ? p.role : 'civ';
	}

	function _roleHtml(role)
	{
		let img = (role == 'civ') ? '' : '<img src="images/' + role + '.png">';
		return '<span class="role ' + role + '">' + img + _esc(_s[role]) + '</span>';
	}

	// The player killed the first night - the one who leaves the legacy (see check_game_result() in include/game.php).
	function _isFirstShot(p)
	{
		return isSet(p.death) && p.death != null && typeof p.death == 'object' && p.death.type == 'night' && p.death.round == 1;
	}

	//-------------------------------------------------------------------------------------------------
	// what was entered into the game
	//-------------------------------------------------------------------------------------------------
	function _renderFeatures()
	{
		let html = '';
		for (const f of _data.features)
		{
			html += '<label class="ge-feat" title="' + _esc(f[2]) + '"><input type="checkbox"' + (_has(f[0]) ? ' checked' : '') +
				' onchange="gameEditor.setFeature(\'' + f[0] + '\', this.checked)"> ' + _esc(f[1]) + '</label>';
		}
		$('#ge-features').html(html);
	}

	function _featureName(letter)
	{
		for (const f of _data.features)
		{
			if (f[0] == letter)
			{
				return f[1];
			}
		}
		return letter;
	}

	// What else goes with a letter: the details of the deaths and the legacy of the first shot need the deaths, the votes to kill all the votes,
	// the times of the warnings the warnings or the technical fouls.
	function _withFeature(letters, letter, on)
	{
		let set = {};
		for (const c of letters)
		{
			set[c] = true;
		}
		if (on)
		{
			set[letter] = true;
			if ('utcfl'.indexOf(letter) >= 0)
			{
				set['d'] = true;
			}
			if (letter == 'k')
			{
				set['v'] = true;
			}
			if (letter == 'r' && !set['w'] && !set['x'])
			{
				set['w'] = true;
			}
		}
		else
		{
			delete set[letter];
			if (letter == 'd')
			{
				delete set['u'];
				delete set['t'];
				delete set['c'];
				delete set['f'];
				delete set['l'];
			}
			if (letter == 'v')
			{
				delete set['k'];
			}
			if (!set['w'] && !set['x'])
			{
				delete set['r'];
			}
		}
		let result = '';
		for (const f of _data.features)
		{
			if (set[f[0]])
			{
				result += f[0];
			}
		}
		for (const c in set) // letters the editor does not show are kept as they are
		{
			if (result.indexOf(c) < 0)
			{
				result += c;
			}
		}
		return result;
	}

	this.setFeature = function(letter, on)
	{
		let features = _withFeature(_game.features, letter, on);
		if (on)
		{
			_game.features = features;
			_changed(true);
			return;
		}

		let removed = [];
		for (const c of _game.features)
		{
			if (features.indexOf(c) < 0 && 'ef'.indexOf(c) < 0) // saying the time is estimated or the deaths unknown takes nothing away
			{
				removed.push(_featureName(c));
			}
		}
		let apply = function()
		{
			// What goes with a letter is taken away by the site, the way it is when the game is saved (see
			// Game::cleanup_features()): the editor would only get it wrong.
			let game = structuredClone(_game);
			game.features = features;
			_post('check', { normalize: 1, json: JSON.stringify(game) }, function(obj)
			{
				_game = isSet(obj.game) ? obj.game : game; // a game the check throws on is not cleaned: it says why
				_changed(true);
			});
		};
		if (removed.length > 0)
		{
			dlg.yesNo(_s.removeFeature.replace('[0]', removed.join(', ')), null, null, apply, _renderFeatures);
		}
		else
		{
			apply();
		}
	}

	//-------------------------------------------------------------------------------------------------
	// the game
	//-------------------------------------------------------------------------------------------------
	function _renderGame()
	{
		let winner = isSet(_game.winner) ? _game.winner : '';
		let html = '<div class="ge-fields">';
		html += '<label class="ge-field"><span>' + _esc(_s.winner) + '</span><select onchange="gameEditor.setWinner(this.value)">';
		html += '<option value="civ"' + (winner == 'civ' ? ' selected' : '') + '>' + _esc(_s.townWon) + '</option>';
		html += '<option value="maf"' + (winner == 'maf' ? ' selected' : '') + '>' + _esc(_s.mafiaWon) + '</option>';
		html += '<option value="tie"' + (winner == 'tie' ? ' selected' : '') + '>' + _esc(_s.tie) + '</option>';
		html += '</select><em id="ge-winner-hint" class="ge-hint"></em></label>';

		// A tie is checked by the round the game ended in (see check_tie() in include/game.php): it is asked for a tie only.
		if (winner == 'tie')
		{
			html += '<label class="ge-field"><span>' + _esc(_s.endRound) + '</span><input type="number" min="0" value="' +
				(isSet(_game.endRound) ? _game.endRound : '') + '" onchange="gameEditor.setEndRound(this.value)"></label>';
		}

		let moderator = isSet(_game.moderator) && _game.moderator != null ? _game.moderator : {};
		html += '<label class="ge-field"><span>' + _esc(_s.moderator) + '</span><input type="text" class="ge-user" id="ge-moderator" data-seat="-1" placeholder="' +
			_esc(_s.selectPlayer) + '" value="' + _esc(isSet(moderator.name) ? moderator.name : '') + '"></label>';

		html += _eventHtml();
		html += _numHtml('tableNum');
		html += _numHtml('gameNum');

		let rating = !isSet(_game.rating) || _game.rating;
		html += '<label class="ge-field ge-check"><input type="checkbox"' + (rating ? ' checked' : '') + ' onchange="gameEditor.setRating(this.checked)"> ' + _esc(_s.rating) + '</label>';

		// Whoever edits the game cancels it, as a referee does by accepting an objection to it (api/ops/objection.php).
		let canceled = isSet(_game.canceled) && _game.canceled;
		html += '<label class="ge-field ge-check" title="' + _esc(_s.gameCanceledHint) + '"><input type="checkbox"' + (canceled ? ' checked' : '') +
			' onchange="gameEditor.setCanceled(this.checked)"> ' + _esc(_s.gameCanceled) + '</label>';

		html += '<label class="ge-field ge-wide"><span>' + _esc(_s.gameComment) + '</span><textarea rows="2" onchange="gameEditor.setGameComment(this.value)">' +
			_esc(isSet(_game.comment) ? _game.comment : '') + '</textarea></label>';
		html += '</div>';
		$('#ge-game').html(html);
		_initUserInput($('#ge-moderator'));
		_renderInfo();
	}

	function _eventById(id)
	{
		for (const e of _data.events)
		{
			if (e.id == id)
			{
				return e;
			}
		}
		return null;
	}

	function _eventName(e)
	{
		let name = (e.tournamentName != '' ? e.tournamentName + ': ' : '') + e.name;
		let was = _eventById(_data.game.eventId);
		if (was != null && was.clubId != e.clubId)
		{
			name += ', ' + e.clubName;
		}
		return name + ' (' + e.date + ')';
	}

	// The game day of the game: it can be moved to another one it was played in the time of - from a round of
	// a tournament to another (see movable_to() in game_edit.php).
	function _eventHtml()
	{
		let html = '<label class="ge-field ge-wide"><span>' + _esc(_s.event) + '</span><select onchange="gameEditor.setEvent(this.value)">';
		for (const e of _data.events)
		{
			html += '<option value="' + e.id + '"' + (e.id == _game.eventId ? ' selected' : '') + '>' + _esc(_eventName(e)) + '</option>';
		}
		html += '</select>';
		let was = _eventById(_data.game.eventId);
		if (_game.eventId != _data.game.eventId && was != null)
		{
			let hint = _s.eventMoved.replace('[0]', _eventName(was));
			if (_gameNum(_data.game) != null)
			{
				// What happens to the numbers there - see Game::close_up_numbers() in include/game.php.
				hint += ' ' + (was.seated ? _s.keepNums : _s.closeUp);
			}
			let place = _eventById(_game.eventId).place;
			if (place != null && place[0] == _tableNum(_game) && place[1] == _gameNum(_game))
			{
				hint += ' ' + _s.bySeating;
			}
			html += '<em class="ge-hint">' + _esc(hint) + '</em>';
		}
		return html + '</label>';
	}

	// The club and the tournament of a game are the ones of its game day; the change op makes sure of it too.
	this.setEvent = function(id)
	{
		let e = _eventById(id);
		if (e == null)
		{
			return;
		}
		_game.eventId = e.id;
		_game.clubId = e.clubId;
		if (e.tournamentId > 0)
		{
			_game.tournamentId = e.tournamentId;
		}
		else
		{
			delete _game.tournamentId;
		}

		// Back where it was, the game takes its numbers back. Elsewhere it is where the seating there puts its
		// players (see movable_to() in game_edit.php), and when it does not, the next game at its table.
		let place = e.id == _data.game.eventId ? null : e.place;
		if (e.id == _data.game.eventId)
		{
			_setNum('tableNum', _data.game.tableNum);
			_setNum('gameNum', _data.game.gameNum);
		}
		else if (place != null)
		{
			_game.tableNum = place[0];
			_game.gameNum = place[1];
		}
		else if (isSet(_game.gameNum))
		{
			let table = _tableNum(_game);
			let max = 0;
			for (const u of e.used)
			{
				if (u[0] == table && u[1] > max)
				{
					max = u[1];
				}
			}
			_game.gameNum = max + 1;
		}
		_renderGame();
		_changed();
	}

	function _tableNum(game)
	{
		return isSet(game.tableNum) ? game.tableNum : null;
	}

	function _gameNum(game)
	{
		return isSet(game.gameNum) ? game.gameNum : null;
	}

	function _setNum(name, value)
	{
		let n = parseInt(value);
		if (isNaN(n) || n < 1)
		{
			delete _game[name];
		}
		else
		{
			_game[name] = n;
		}
	}

	function _numHtml(name)
	{
		return '<label class="ge-field"><span>' + _esc(_s[name]) + '</span><input type="number" min="1" value="' +
			(isSet(_game[name]) ? _game[name] : '') + '" onchange="gameEditor.setNum(\'' + name + '\', this.value)"></label>';
	}

	this.setNum = function(name, value)
	{
		_setNum(name, value);
		_changed();
	}

	// The game takes a number that another game of its game day has - the change op does not let it either. Only
	// when the numbers or the game day are changed: a game day may have such games from before.
	function _numIssue()
	{
		let table = _tableNum(_game);
		let num = _gameNum(_game);
		let e = _eventById(_game.eventId);
		if (num == null || e == null || (_game.eventId == _data.game.eventId && table == _tableNum(_data.game) && num == _gameNum(_data.game)))
		{
			return null;
		}
		for (const u of e.used)
		{
			if (u[0] == table && u[1] == num)
			{
				return table == null ? _s.numTakenNoTable.replace('[0]', num) : _s.numTaken.replace('[0]', num).replace('[1]', table);
			}
		}
		return null;
	}

	this.setWinner = function(winner)
	{
		_game.winner = winner;
		_renderGame();
		_changed();
	}

	this.setEndRound = function(value)
	{
		let n = parseInt(value);
		if (isNaN(n) || n < 0)
		{
			delete _game.endRound;
		}
		else
		{
			_game.endRound = n;
		}
		_changed();
	}

	this.setRating = function(on)
	{
		if (on)
		{
			delete _game.rating;
		}
		else
		{
			_game.rating = false;
		}
		_changed();
	}

	this.setCanceled = function(on)
	{
		if (on)
		{
			_game.canceled = true;
		}
		else
		{
			delete _game.canceled;
		}
		_changed();
	}

	this.setGameComment = function(text)
	{
		text = text.trim();
		if (text.length > 0)
		{
			_game.comment = text;
		}
		else
		{
			delete _game.comment;
		}
		_changed();
	}

	//-------------------------------------------------------------------------------------------------
	// the players
	//-------------------------------------------------------------------------------------------------
	function _bonusOf(p)
	{
		let b = { points: 0, title: '' };
		if (isSet(p.bonus))
		{
			let parts = isArray(p.bonus) ? p.bonus : [p.bonus];
			for (const part of parts)
			{
				if (isNumber(part))
				{
					b.points = part;
				}
				else if (isString(part))
				{
					b.title = part;
				}
			}
		}
		return b;
	}

	function _renderPlayers()
	{
		let legacy = _has('l') && _has('d');
		let html = '<table class="tbl game-players ge-players"><thead><tr><th class="num">' + _esc(_s.num) + '</th><th>' + _esc(_s.player) +
			'</th><th>' + _esc(_s.role) + '</th><th>' + _esc(_s.bonus) + '</th><th>' + _esc(_s.comment) + '</th>' +
			(legacy ? '<th>' + _esc(_s.legacy) + '</th>' : '') + '</tr></thead><tbody>';
		for (let i = 0; i < 10; ++i)
		{
			let p = _game.players[i];
			let role = _role(p);
			let out = isSet(p.death) && p.death != null && p.death !== false;
			html += '<tr id="ge-row-' + (i + 1) + '" class="role-' + role + (out ? ' is-out' : '') + '"><td class="num"><b>' + (i + 1) + '</b></td>';

			html += '<td><input type="text" class="ge-user" data-seat="' + i + '" placeholder="' + _esc(_s.selectPlayer) + '" value="' +
				_esc(isSet(p.name) ? p.name : '') + '"></td>';

			html += '<td class="ge-role">' + _roleHtml(role) + '<select title="' + _esc(_s.exchange) + '" onchange="gameEditor.exchangeRoles(' + i + ', this.value)"><option value="">&#8644;</option>';
			for (let j = 0; j < 10; ++j)
			{
				let other = _role(_game.players[j]);
				if (other != role)
				{
					html += '<option value="' + j + '">' + (j + 1) + ' - ' + _esc(_s[other]) + '</option>';
				}
			}
			html += '</select></td>';

			let b = _bonusOf(p);
			html += '<td class="ge-bonus"><input type="number" step="0.1" value="' + (b.points != 0 ? b.points : '') + '" onchange="gameEditor.setBonusPoints(' + i + ', this.value)">';
			html += '<select onchange="gameEditor.setBonusTitle(' + i + ', this.value)">';
			for (const t of ['', 'bestPlayer', 'bestMove', 'worstMove'])
			{
				html += '<option value="' + t + '"' + (b.title == t ? ' selected' : '') + '>' + _esc(t == '' ? _s.noTitle : _s[t]) + '</option>';
			}
			html += '</select></td>';

			html += '<td><input type="text" class="ge-comment" value="' + _esc(isSet(p.comment) ? p.comment : '') + '" onchange="gameEditor.setComment(' + i + ', this.value)"></td>';

			if (legacy)
			{
				html += '<td class="ge-legacy">';
				if (_isFirstShot(p))
				{
					let l = isArray(p.legacy) ? p.legacy : [];
					for (let k = 0; k < 3; ++k)
					{
						html += '<select onchange="gameEditor.setLegacy(' + i + ', ' + k + ', this.value)"><option value=""></option>';
						for (let j = 1; j <= 10; ++j)
						{
							html += '<option value="' + j + '"' + (l[k] == j ? ' selected' : '') + '>' + j + '</option>';
						}
						html += '</select>';
					}
				}
				html += '</td>';
			}
			html += '</tr>';
		}
		html += '</tbody></table>';
		$('#ge-players').html(html);
		$('#ge-players input.ge-user').each(function() { _initUserInput($(this)); });
		_markIssues();
	}

	// As the game client does it (see _gameExchangeRoles() in js/src/game.js): the roles change places, and
	// the shots go with the role of the mafia to whoever has it now.
	this.exchangeRoles = function(i, j)
	{
		if (j === '' || j == null)
		{
			return;
		}
		j = parseInt(j);
		let p1 = _game.players[i];
		let p2 = _game.players[j];
		let r1 = _role(p1);
		let r2 = _role(p2);
		if (r1 == r2)
		{
			return;
		}
		if (r2 == 'civ')
		{
			delete p1.role;
		}
		else
		{
			p1.role = r2;
		}
		if (r1 == 'civ')
		{
			delete p2.role;
		}
		else
		{
			p2.role = r1;
		}
		if (isSet(p1.shooting) && !isSet(p2.shooting))
		{
			p2.shooting = p1.shooting;
			delete p1.shooting;
		}
		else if (isSet(p2.shooting) && !isSet(p1.shooting))
		{
			p1.shooting = p2.shooting;
			delete p2.shooting;
		}
		_renderPlayers();
		_changed();
	}

	function _setBonus(i, points, title)
	{
		let p = _game.players[i];
		if (points != 0 && title != '')
		{
			p.bonus = [points, title];
		}
		else if (points != 0)
		{
			p.bonus = points;
		}
		else if (title != '')
		{
			p.bonus = title;
		}
		else
		{
			delete p.bonus;
		}
		_changed();
	}

	this.setBonusPoints = function(i, value)
	{
		let points = parseFloat(value);
		if (isNaN(points))
		{
			points = 0;
		}
		points = Math.round(points * 100) / 100;
		_setBonus(i, points, _bonusOf(_game.players[i]).title);
	}

	this.setBonusTitle = function(i, title)
	{
		_setBonus(i, _bonusOf(_game.players[i]).points, title);
	}

	this.setComment = function(i, text)
	{
		let p = _game.players[i];
		text = text.trim();
		if (text.length > 0)
		{
			p.comment = text;
		}
		else
		{
			delete p.comment;
		}
		_changed();
	}

	this.setLegacy = function(i, k, value)
	{
		let p = _game.players[i];
		let l = isArray(p.legacy) ? p.legacy.slice() : [];
		while (l.length < 3)
		{
			l.push(null);
		}
		l[k] = value === '' ? null : parseInt(value);
		let result = [];
		for (const n of l)
		{
			if (n != null && result.indexOf(n) < 0)
			{
				result.push(n);
			}
		}
		if (result.length > 0)
		{
			p.legacy = result;
		}
		else
		{
			delete p.legacy;
		}
		_renderPlayers();
		_changed();
	}

	// The seat given to a user - or the moderator, seat -1. The same user is taken off the seat they had,
	// as the game client does (see gameSetPlayer() in js/src/game.js): one person sits in one place.
	function _setUser(seat, id, name)
	{
		id = parseInt(id);
		if (isNaN(id) || id <= 0)
		{
			id = 0;
			name = '';
		}
		if (id > 0)
		{
			for (let j = 0; j < 10; ++j)
			{
				let p = _game.players[j];
				if (j != seat && p.id == id)
				{
					p.id = 0;
					p.name = '';
				}
			}
			if (seat >= 0 && isSet(_game.moderator) && _game.moderator != null && _game.moderator.id == id)
			{
				_game.moderator = { id: 0 };
			}
		}
		if (seat < 0)
		{
			_game.moderator = { id: id };
			if (name != '')
			{
				_game.moderator.name = name;
			}
		}
		else
		{
			_game.players[seat].id = id;
			_game.players[seat].name = name;
		}
		_renderGame();
		_renderPlayers();
		_changed();
	}

	// Whom a seat can be given to: who is registered for the game day and who played the game first, then
	// anybody the site finds by the name.
	function _initUserInput(input)
	{
		input.autocomplete(
		{
			source: function(request, response)
			{
				let term = request.term.toLowerCase();
				let list = [];
				let ids = {};
				for (const r of _data.regs)
				{
					if (term == '' || r.name.toLowerCase().indexOf(term) >= 0)
					{
						list.push({ id: r.id, label: r.name, value: r.name });
						ids[r.id] = true;
					}
				}
				if (term == '')
				{
					list.unshift({ id: 0, label: _s.unknownPlayer, value: '' });
					response(list);
					return;
				}
				$.getJSON('api/control/user.php', { term: request.term, num: 12, must: 1 }, function(found)
				{
					for (const u of found)
					{
						if (!ids[u.id])
						{
							list.push({ id: u.id, label: u.label, value: u.name });
						}
					}
					response(list);
				}).fail(function() { response(list); });
			},
			select: function(event, ui)
			{
				_setUser(parseInt(input.data('seat')), ui.item.id, ui.item.value);
				return false;
			},
			minLength: 0
		})
		.on('focus', function() { $(this).autocomplete('search', ''); })
		.on('change', function() // typed and left without choosing: what was there is put back
		{
			let seat = parseInt(input.data('seat'));
			let p = seat < 0 ? _game.moderator : _game.players[seat];
			input.val(isSet(p) && p != null && isSet(p.name) ? p.name : '');
		});
	}

	//-------------------------------------------------------------------------------------------------
	// rounds
	//-------------------------------------------------------------------------------------------------
	var _extraRounds = 0; // the rounds added on the page after the last one anything happened in

	function _lastRound()
	{
		return (_info != null && isNumber(_info.lastRound) ? _info.lastRound : 0) + _extraRounds;
	}

	function _roundInfo(r)
	{
		if (_info != null && isArray(_info.rounds) && r < _info.rounds.length && !isSet(_info.rounds[r].error))
		{
			return _info.rounds[r];
		}
		return null;
	}

	function _allSeats()
	{
		return [1, 2, 3, 4, 5, 6, 7, 8, 9, 10];
	}

	// Who was at the table in the night or in the day of a round, as the site works it out; everybody when it can not.
	function _alive(r, night)
	{
		let ri = _roundInfo(r);
		let list = (ri == null) ? null : (night ? ri.aliveNight : ri.aliveDay);
		return isArray(list) ? list : _allSeats();
	}

	function _seatName(n)
	{
		let p = _game.players[n - 1];
		return n + (isSet(p) && isString(p.name) && p.name != '' ? '. ' + p.name : '');
	}

	function _seatSelect(handler, selected, seats, emptyText, id)
	{
		selected = (selected == null || selected === '') ? 0 : parseInt(selected);
		let html = '<select' + (isSet(id) ? ' id="' + id + '"' : '') + ' onchange="' + handler + '">';
		html += '<option value="">' + _esc(isSet(emptyText) ? emptyText : '—') + '</option>';
		let shown = false;
		for (const n of seats)
		{
			html += '<option value="' + n + '"' + (selected == n ? ' selected' : '') + '>' + _esc(_seatName(n)) + '</option>';
			shown = shown || selected == n;
		}
		if (selected > 0 && !shown) // what is written is shown even when it can not be chosen: the check says what is wrong with it
		{
			html += '<option value="' + selected + '" selected>' + _esc(_seatName(selected)) + '</option>';
		}
		return html + '</select>';
	}

	function _seatValue(value)
	{
		let n = parseInt(value);
		return isNaN(n) ? null : n;
	}

	// A field holding an entry per round: nominating, voting, shooting (the last starts from night 1).
	function _getAt(p, field, i)
	{
		return isArray(p[field]) && i < p[field].length ? p[field][i] : null;
	}

	function _setAt(p, field, i, value)
	{
		if (!isArray(p[field]))
		{
			p[field] = [];
		}
		let a = p[field];
		while (a.length <= i)
		{
			a.push(null);
		}
		a[i] = value;
		while (a.length > 0 && a[a.length - 1] == null)
		{
			a.pop();
		}
		if (a.length == 0)
		{
			delete p[field];
		}
	}

	// The seats in the order they speak in a day, from the one the site says speaks first.
	function _speakOrder(r, seats)
	{
		let ri = _roundInfo(r);
		let first = (ri != null && ri.firstSpeaker > 0) ? ri.firstSpeaker : 1;
		let order = [];
		for (let k = 0; k < 10; ++k)
		{
			let n = (first - 1 + k) % 10 + 1;
			if (seats.indexOf(n) >= 0)
			{
				order.push(n);
			}
		}
		return order;
	}

	// forId: the id of the one control of the line, whose caption the title then is.
	function _line(title, cells, result, forId)
	{
		let head = isSet(forId)
			? '<label class="ge-line-title" for="' + forId + '">' + title + '</label>'
			: '<span class="ge-line-title">' + title + '</span>';
		return '<div class="ge-line">' + head + '<div class="ge-cells">' + cells + '</div>' +
			(isSet(result) && result != '' ? '<span class="ge-result">' + _esc(result) + '</span>' : '') + '</div>';
	}

	function _pick(label, control)
	{
		return '<label class="ge-pick"><span>' + label + '</span>' + control + '</label>';
	}

	function _checkedIn(who, r)
	{
		for (let i = 0; i < 10; ++i)
		{
			if (_game.players[i][who] === r)
			{
				return i + 1;
			}
		}
		return 0;
	}

	function _nightHtml(r)
	{
		let rows = '';
		if (r == 0)
		{
			if (_has('a'))
			{
				let nights = 3;
				for (const p of _game.players)
				{
					if (isNumber(p.arranged))
					{
						nights = Math.max(nights, p.arranged + 1);
					}
				}
				let cells = '';
				for (let n = 1; n <= nights; ++n)
				{
					let seat = 0;
					for (let i = 0; i < 10; ++i)
					{
						if (_game.players[i].arranged === n)
						{
							seat = i + 1;
						}
					}
					cells += _pick(_esc(_s.night.replace('[0]', n)), _seatSelect('gameEditor.setArranged(' + n + ', this.value)', seat, _allSeats()));
				}
				rows += _line(_esc(_s.arrangement), cells);
			}
		}
		else
		{
			let alive = _alive(r, true);
			if (_has('h'))
			{
				let cells = '';
				for (let i = 0; i < 10; ++i)
				{
					let p = _game.players[i];
					let role = _role(p);
					let shot = _getAt(p, 'shooting', r - 1);
					if ((role == 'maf' || role == 'don') && (alive.indexOf(i + 1) >= 0 || shot != null))
					{
						cells += _pick(_roleHtml(role) + ' ' + (i + 1), _seatSelect('gameEditor.setShot(' + i + ', ' + r + ', this.value)', shot, alive));
					}
				}
				let ri = _roundInfo(r);
				let result = '';
				if (ri != null && isNumber(ri.nightKill))
				{
					result = ri.nightKill > 0 ? _s.nightKill.replace('[0]', _seatName(ri.nightKill)) : _s.nobodyKilled;
				}
				rows += _line(_esc(_s.shooting), cells, result);
			}
			if (_has('g'))
			{
				rows += _line(_esc(_s.donCheck), _seatSelect('gameEditor.setCheck(\'don\', ' + r + ', this.value)', _checkedIn('don', r), alive, undefined, 'ge-check-don-' + r), undefined, 'ge-check-don-' + r);
			}
			if (_has('s'))
			{
				rows += _line(_esc(_s.sheriffCheck), _seatSelect('gameEditor.setCheck(\'sheriff\', ' + r + ', this.value)', _checkedIn('sheriff', r), alive, undefined, 'ge-check-sheriff-' + r), undefined, 'ge-check-sheriff-' + r);
			}
		}
		if (rows == '')
		{
			return '';
		}
		return '<div class="ge-phase is-night"><h4>' + _esc(_s.night.replace('[0]', r)) + '</h4>' + rows + '</div>';
	}

	function _dayHtml(r)
	{
		let ri = _roundInfo(r);
		let alive = _alive(r, false);
		let rows = '';
		if (_has('n'))
		{
			let cells = '';
			for (const n of _speakOrder(r, alive))
			{
				cells += _pick(n, _seatSelect('gameEditor.setNomination(' + (n - 1) + ', ' + r + ', this.value)', _getAt(_game.players[n - 1], 'nominating', r), alive));
			}
			let result = '';
			if (ri != null && isArray(ri.nominees))
			{
				result = ri.nominees.length > 0 ? _s.nominees.replace('[0]', ri.nominees.join(', ')) : _s.nobodyNominated;
			}
			rows += _line(_esc(_s.nominating), cells, result);
		}
		if (_has('v'))
		{
			rows += _votingHtml(r, ri, alive);
		}
		if (rows == '')
		{
			return '';
		}
		let first = (ri != null && ri.firstSpeaker > 0) ? ' <small>' + _esc(_s.firstSpeaker.replace('[0]', _seatName(ri.firstSpeaker))) + '</small>' : '';
		if (isSet(_info) && _info != null && isArray(_info.rounds) && r < _info.rounds.length && isSet(_info.rounds[r].error))
		{
			first += ' <small class="ge-bad-text">' + _esc(_s.roundUnknown.replace('[0]', _info.rounds[r].error)) + '</small>';
		}
		return '<div class="ge-phase is-day"><h4>' + _esc(_s.day.replace('[0]', r)) + first + '</h4>' + rows + '</div>';
	}

	// The votes of a day: a column per count. The candidates of the first count are the nominees, of every next one
	// whoever tied in the count before - as the site works it out. A column more is offered after a tie.
	function _votingHtml(r, ri, alive)
	{
		let nominees = (ri != null && isArray(ri.nominees)) ? ri.nominees : [];
		let counts = (ri != null && isArray(ri.counts)) ? ri.counts : [];
		let cands = [nominees];
		for (let k = 0; k < counts.length && counts[k].length > 1; ++k)
		{
			// a recount that ties the same players again is not counted once more: then the town votes to kill them all
			if (k > 0 && counts[k].length == cands[k].length && counts[k].every(function(n) { return cands[k].indexOf(n) >= 0; }))
			{
				break;
			}
			cands.push(counts[k]);
		}
		while (cands.length < counts.length) // written beyond what the ties say: shown so that it can be taken away
		{
			cands.push(cands[cands.length - 1]);
		}
		if (cands.length == 1 && nominees.length < 2 && counts.length == 0)
		{
			return '';
		}
		let lift = _has('k') && (ri != null && (ri.liftVotes != null || (counts.length >= 2 && counts[counts.length - 1].length > 1)));

		let voters = alive.slice();
		for (let i = 0; i < 10; ++i)
		{
			if (_getAt(_game.players[i], 'voting', r) != null && voters.indexOf(i + 1) < 0)
			{
				voters.push(i + 1);
			}
		}
		voters.sort(function(a, b) { return a - b; });

		let html = '<table class="ge-votes"><thead><tr><th>' + _esc(_s.player) + '</th>';
		for (let k = 0; k < cands.length; ++k)
		{
			html += '<th>' + _esc(_s.count.replace('[0]', k + 1)) + '<br><small>' + _esc(cands[k].join(', ')) + '</small></th>';
		}
		html += (lift ? '<th>' + _esc(_s.killAll) + '</th>' : '') + '</tr></thead><tbody>';
		for (const n of voters)
		{
			let v = _getAt(_game.players[n - 1], 'voting', r);
			let a = (v == null) ? [] : (isArray(v) ? v : [v]);
			html += '<tr><td>' + _esc(_seatName(n)) + '</td>';
			for (let k = 0; k < cands.length; ++k)
			{
				let vote = (k < a.length && isNumber(a[k])) ? a[k] : null;
				html += '<td>' + _seatSelect('gameEditor.setVote(' + (n - 1) + ', ' + r + ', ' + k + ', this.value)', vote, cands[k]) + '</td>';
			}
			if (lift)
			{
				let on = a.length > 0 && a[a.length - 1] === true;
				html += '<td><input type="checkbox"' + (on ? ' checked' : '') + ' onchange="gameEditor.setLift(' + (n - 1) + ', ' + r + ', this.checked)"></td>';
			}
			html += '</tr>';
		}
		html += '</tbody></table>';

		let result = '';
		if (ri != null)
		{
			if (ri.canceled)
			{
				result = _s.canceled;
			}
			else if (isArray(ri.out) && ri.out.length > 0)
			{
				result = _s.votedOut.replace('[0]', ri.out.map(_seatName).join(', '));
			}
			else
			{
				result = _s.nobodyVotedOut;
			}
		}
		return _line(_esc(_s.voting), html, result);
	}

	function _renderRounds()
	{
		let any = _has('a') || _has('h') || _has('g') || _has('s') || _has('n') || _has('v');
		$('#ge-rounds-section').toggle(any);
		if (!any)
		{
			return;
		}
		let html = '';
		let last = _lastRound();
		for (let r = 0; r <= last; ++r)
		{
			let round = _nightHtml(r) + _dayHtml(r);
			if (round != '')
			{
				html += '<div class="ge-round" id="ge-round-' + r + '">' + round + '</div>';
			}
		}
		html += '<button type="button" class="btn ghost ge-small" onclick="gameEditor.addRound()">' + _esc(_s.addRound) + '</button>';
		$('#ge-rounds').html(html);
		_markIssues();
	}

	this.addRound = function()
	{
		++_extraRounds;
		_renderRounds();
		_renderDeaths();
	}

	this.setArranged = function(night, seat)
	{
		seat = _seatValue(seat);
		for (const p of _game.players)
		{
			if (p.arranged === night)
			{
				delete p.arranged;
			}
		}
		if (seat != null)
		{
			_game.players[seat - 1].arranged = night;
		}
		_changed();
	}

	this.setShot = function(i, r, seat)
	{
		_setAt(_game.players[i], 'shooting', r - 1, _seatValue(seat));
		_changed();
	}

	this.setCheck = function(who, r, seat)
	{
		seat = _seatValue(seat);
		for (const p of _game.players)
		{
			if (p[who] === r)
			{
				delete p[who];
			}
		}
		if (seat != null)
		{
			_game.players[seat - 1][who] = r;
		}
		_changed();
	}

	this.setNomination = function(i, r, seat)
	{
		_setAt(_game.players[i], 'nominating', r, _seatValue(seat));
		_changed();
	}

	// A vote is written as a number when there is one count, as an array of the counts when there are more, and the
	// vote to kill all is the last element of the array when it is there (see "voting" in Game::api_help()).
	function _setVoting(p, r, change)
	{
		let v = _getAt(p, 'voting', r);
		let a = (v == null) ? [] : (isArray(v) ? v.slice() : [v]);
		let lift = (a.length > 0 && isBool(a[a.length - 1])) ? a.pop() : null;
		lift = change(a, lift);
		while (a.length > 0 && a[a.length - 1] == null)
		{
			a.pop();
		}
		if (lift != null)
		{
			a.push(lift);
		}
		_setAt(p, 'voting', r, a.length == 0 ? null : (a.length == 1 && lift == null ? a[0] : a));
	}

	this.setVote = function(i, r, k, seat)
	{
		_setVoting(_game.players[i], r, function(a, lift)
		{
			while (a.length <= k)
			{
				a.push(null);
			}
			a[k] = _seatValue(seat);
			return lift;
		});
		_changed();
	}

	this.setLift = function(i, r, on)
	{
		_setVoting(_game.players[i], r, function(a, lift) { return on ? true : null; });
		_changed();
	}

	//-------------------------------------------------------------------------------------------------
	// deaths and fouls
	//-------------------------------------------------------------------------------------------------
	var _deathTypes = ['day', 'night', 'warnings', 'techFouls', 'kickOut', 'teamKickOut', 'giveUp'];

	// The death of a player taken apart: whatever the game says of it.
	function _deathOf(p)
	{
		let d = { dead: false, round: null, type: null, time: null };
		if (!isSet(p.death) || p.death == null || p.death === false)
		{
			return d;
		}
		d.dead = true;
		if (isNumber(p.death))
		{
			d.round = p.death;
		}
		else if (isString(p.death))
		{
			d.type = p.death;
		}
		else if (typeof p.death == 'object')
		{
			d.round = isNumber(p.death.round) ? p.death.round : null;
			d.type = isString(p.death.type) ? p.death.type : null;
			d.time = (isSet(p.death.time) && typeof p.death.time == 'object') ? p.death.time : null;
		}
		return d;
	}

	// ... and put back together the way the features say a death is written (see "death" in Game::api_help()).
	function _makeDeath(i, d)
	{
		if (!d.dead)
		{
			return null;
		}
		let u = _has('u'), t = _has('t'), c = _has('c');
		if (!u && !t && !c)
		{
			return true;
		}
		if (u && !t && !c)
		{
			return d.round != null ? d.round : true;
		}
		if (t && !u && !c)
		{
			return d.type != null ? d.type : true;
		}
		let o = {};
		if (u && d.round != null)
		{
			o.round = d.round;
		}
		if (t && d.type != null)
		{
			o.type = d.type;
		}
		if (c && d.type != 'day' && d.type != 'night')
		{
			o.time = d.time != null ? d.time : { round: d.round != null ? d.round : 0, time: 'speaking', speaker: i + 1 };
		}
		return o;
	}

	function _putDeath(i, d)
	{
		let death = _makeDeath(i, d);
		if (death == null)
		{
			delete _game.players[i].death;
		}
		else
		{
			_game.players[i].death = death;
		}
	}

	function _setDeath(i, change)
	{
		let d = _deathOf(_game.players[i]);
		change(d);
		_putDeath(i, d);
		_renderPlayers();
		_renderDeaths(true);
		_changed();
	}

	this.setDied = function(i, on)
	{
		_setDeath(i, function(d) { d.dead = on; });
	}

	this.setDeathRound = function(i, value)
	{
		_setDeath(i, function(d)
		{
			d.round = value === '' ? null : parseInt(value);
			d.dead = d.round != null || d.type != null || (!_has('t') && !_has('u'));
		});
	}

	this.setDeathType = function(i, value)
	{
		_setDeath(i, function(d)
		{
			d.type = value === '' ? null : value;
			d.dead = d.round != null || d.type != null;
		});
	}

	// The deaths by the votes and the shots set as the site works them out from the votes and the shots.
	this.deathsByVotes = function()
	{
		if (_info == null || !isArray(_info.rounds))
		{
			return;
		}
		let byVotes = {};
		for (const ri of _info.rounds)
		{
			if (isSet(ri.error))
			{
				continue;
			}
			if (_has('h') && isNumber(ri.nightKill) && ri.nightKill > 0)
			{
				byVotes[ri.nightKill - 1] = { dead: true, round: ri.round, type: 'night', time: null };
			}
			if (_has('v') && isArray(ri.out))
			{
				for (const n of ri.out)
				{
					byVotes[n - 1] = { dead: true, round: ri.round, type: 'day', time: null };
				}
			}
		}
		for (let i = 0; i < 10; ++i)
		{
			let d = _deathOf(_game.players[i]);
			if (isSet(byVotes[i]))
			{
				_putDeath(i, byVotes[i]);
			}
			else if ((d.type == 'night' && _has('h')) || (d.type == 'day' && _has('v')))
			{
				delete _game.players[i].death;
			}
		}
		_renderPlayers();
		_renderDeaths(true);
		_changed();
	}

	function _phaseNeedsSpeaker(time)
	{
		return time == 'speaking' || time == 'night kill speaking' || time == 'day kill speaking' || time == 'voting';
	}

	function _roundSelect(handler, selected, emptyText)
	{
		let html = '<select class="ge-round-sel" onchange="' + handler + '">';
		if (isSet(emptyText))
		{
			html += '<option value="">' + _esc(emptyText) + '</option>';
		}
		let last = Math.max(_lastRound() + 1, selected != null ? selected : 0);
		for (let r = 0; r <= last; ++r)
		{
			html += '<option value="' + r + '"' + (selected === r ? ' selected' : '') + '>' + _esc(_s.round) + ' ' + r + '</option>';
		}
		return html + '</select>';
	}

	// A moment of the game (see Game::add_time_help()): the round, what was happening, who was speaking, whom the
	// town voted for. The path says whose time it is - see _timeAt().
	function _timeHtml(path, t, noSpeaker)
	{
		t = (t != null && typeof t == 'object') ? t : {};
		let html = '<span class="ge-time">' + _roundSelect('gameEditor.setTime(\'' + path + '\', \'round\', this.value)', isNumber(t.round) ? t.round : null);
		html += '<select onchange="gameEditor.setTime(\'' + path + '\', \'time\', this.value)">';
		let known = false;
		for (const phase in _s.phases)
		{
			html += '<option value="' + _esc(phase) + '"' + (t.time == phase ? ' selected' : '') + '>' + _esc(_s.phases[phase]) + '</option>';
			known = known || t.time == phase;
		}
		if (!known)
		{
			html += '<option value="" selected></option>';
		}
		html += '</select>';
		if (!noSpeaker && _phaseNeedsSpeaker(t.time))
		{
			html += _seatSelect('gameEditor.setTime(\'' + path + '\', \'speaker\', this.value)', isNumber(t.speaker) ? t.speaker : null, _allSeats(), _s.speaker);
		}
		if (t.time == 'voting')
		{
			html += _seatSelect('gameEditor.setTime(\'' + path + '\', \'nominee\', this.value)', isNumber(t.nominee) ? t.nominee : null, _allSeats(), _s.nominee);
			html += '<select onchange="gameEditor.setTime(\'' + path + '\', \'votingRound\', this.value)">';
			for (let k = 0; k < 4; ++k)
			{
				html += '<option value="' + (k == 0 ? '' : k) + '"' + ((isNumber(t.votingRound) ? t.votingRound : 0) == k ? ' selected' : '') + '>' + _esc(_s.count.replace('[0]', k + 1)) + '</option>';
			}
			html += '</select>';
		}
		return html + '</span>';
	}

	// Whose a time is: "d.3" - the death of the player at index 3, "w.3.1" - their second warning, "x.3.0" - their
	// first technical foul, "o.3.0" - their first entry on record (the entry is the time itself).
	function _timeAt(path)
	{
		let parts = path.split('.');
		let p = _game.players[parseInt(parts[1])];
		let k = parts.length > 2 ? parseInt(parts[2]) : 0;
		switch (parts[0])
		{
		case 'd':
			if (!isSet(p.death) || p.death == null || typeof p.death != 'object')
			{
				return null;
			}
			if (!isSet(p.death.time) || typeof p.death.time != 'object')
			{
				p.death.time = {};
			}
			return p.death.time;
		case 'w':
			return isArray(p.warnings) && k < p.warnings.length ? p.warnings[k] : null;
		case 'x':
			return isArray(p.techFouls) && k < p.techFouls.length ? p.techFouls[k] : null;
		case 'o':
			return isArray(p.record) && k < p.record.length ? p.record[k] : null;
		}
		return null;
	}

	this.setTime = function(path, field, value)
	{
		let t = _timeAt(path);
		if (t == null)
		{
			return;
		}
		if (value === '')
		{
			delete t[field];
		}
		else
		{
			t[field] = (field == 'time') ? value : parseInt(value);
		}
		if (field == 'time')
		{
			if (!_phaseNeedsSpeaker(value) || path.charAt(0) == 'o')
			{
				delete t.speaker;
			}
			if (value != 'voting')
			{
				delete t.nominee;
				delete t.votingRound;
			}
		}
		_renderDeaths(true);
		_changed();
	}

	// Warnings and technical fouls: when each was given (r), or only how many there were.
	function _foulsHtml(i, field, max)
	{
		let p = _game.players[i];
		if (!_has('r'))
		{
			let n = isNumber(p[field]) ? p[field] : (isArray(p[field]) ? p[field].length : 0);
			let html = '<select onchange="gameEditor.setFoulCount(' + i + ', \'' + field + '\', this.value)">';
			for (let k = 0; k <= max; ++k)
			{
				html += '<option value="' + k + '"' + (n == k ? ' selected' : '') + '>' + k + '</option>';
			}
			return html + '</select>';
		}
		let html = '';
		let list = isArray(p[field]) ? p[field] : [];
		for (let k = 0; k < list.length; ++k)
		{
			html += '<div class="ge-entry">' + _timeHtml(field.charAt(0) == 'w' ? 'w.' + i + '.' + k : 'x.' + i + '.' + k, list[k]) +
				'<button type="button" class="ge-x" title="' + _esc(_s.remove) + '" onclick="gameEditor.removeFoul(' + i + ', \'' + field + '\', ' + k + ')">&times;</button></div>';
		}
		if (list.length < max)
		{
			html += '<button type="button" class="ge-plus" title="' + _esc(_s.add) + '" onclick="gameEditor.addFoul(' + i + ', \'' + field + '\')">+</button>';
		}
		return html;
	}

	this.setFoulCount = function(i, field, value)
	{
		let n = parseInt(value);
		if (n > 0)
		{
			_game.players[i][field] = n;
		}
		else
		{
			delete _game.players[i][field];
		}
		_changed();
	}

	this.addFoul = function(i, field)
	{
		let p = _game.players[i];
		if (!isArray(p[field]))
		{
			p[field] = [];
		}
		p[field].push({ round: _lastRound(), time: 'speaking', speaker: i + 1 });
		_renderDeaths(true);
		_changed();
	}

	this.removeFoul = function(i, field, k)
	{
		let p = _game.players[i];
		if (isArray(p[field]))
		{
			p[field].splice(k, 1);
			if (p[field].length == 0)
			{
				delete p[field];
			}
		}
		_renderDeaths(true);
		_changed();
	}

	// What a player left on record: an entry per speech, its moment and the players named - town as a number,
	// mafia as a number with a minus (see check_on_record() in include/game.php).
	function _recordHtml(i)
	{
		let p = _game.players[i];
		let list = isArray(p.record) ? p.record : [];
		let html = '';
		for (let k = 0; k < list.length; ++k)
		{
			let r = list[k];
			let names = isArray(r.record) ? r.record.join(' ') : '';
			html += '<div class="ge-entry">' + _timeHtml('o.' + i + '.' + k, r, true) +
				'<input type="text" class="ge-record" value="' + _esc(names) + '" title="' + _esc(_s.onRecordHint) + '" onchange="gameEditor.setRecord(' + i + ', ' + k + ', this.value)">' +
				'<button type="button" class="ge-x" title="' + _esc(_s.remove) + '" onclick="gameEditor.removeRecord(' + i + ', ' + k + ')">&times;</button></div>';
		}
		html += '<button type="button" class="ge-plus" title="' + _esc(_s.add) + '" onclick="gameEditor.addRecord(' + i + ')">+</button>';
		return html;
	}

	this.setRecord = function(i, k, text)
	{
		let r = _timeAt('o.' + i + '.' + k);
		if (r == null)
		{
			return;
		}
		r.record = [];
		for (const part of text.split(/[\s,;]+/))
		{
			let n = parseInt(part);
			if (!isNaN(n) && n != 0 && Math.abs(n) <= 10)
			{
				r.record.push(n);
			}
		}
		_renderDeaths(true);
		_changed();
	}

	this.addRecord = function(i)
	{
		let p = _game.players[i];
		if (!isArray(p.record))
		{
			p.record = [];
		}
		p.record.push({ round: _lastRound(), time: 'speaking', record: [] });
		_renderDeaths(true);
		_changed();
	}

	this.removeRecord = function(i, k)
	{
		let p = _game.players[i];
		if (isArray(p.record))
		{
			p.record.splice(k, 1);
			if (p.record.length == 0)
			{
				delete p.record;
			}
		}
		_renderDeaths(true);
		_changed();
	}

	// Whether something is being typed in a container: it is not drawn again under the fingers.
	function _typing(container)
	{
		let a = document.activeElement;
		return a != null && a.tagName == 'INPUT' && a.type == 'text' && $(a).closest(container).length > 0;
	}

	function _renderDeaths(force)
	{
		let d = _has('d'), w = _has('w'), x = _has('x'), o = _has('o');
		$('#ge-deaths-section').toggle(d || w || x || o);
		if (!(d || w || x || o) || (!force && _typing('#ge-deaths')))
		{
			return;
		}
		let u = _has('u'), t = _has('t'), c = _has('c');
		let html = '';
		if (d && u && t && (_has('v') || _has('h')))
		{
			html += '<p class="ge-hint"><button type="button" class="btn ghost ge-small" onclick="gameEditor.deathsByVotes()">' + _esc(_s.deathsByVotes) + '</button> ' + _esc(_s.deathsByVotesHint) + '</p>';
		}
		html += '<div class="sheet scroll"><table class="tbl game-players ge-deaths"><thead><tr><th class="num">' + _esc(_s.num) + '</th><th>' + _esc(_s.player) + '</th>';
		if (d)
		{
			if (!u && !t)
			{
				html += '<th>' + _esc(_s.died) + '</th>';
			}
			html += (u ? '<th>' + _esc(_s.round) + '</th>' : '') + (t ? '<th>' + _esc(_s.deathType) + '</th>' : '') + (c ? '<th>' + _esc(_s.deathTime) + '</th>' : '');
		}
		html += (w ? '<th>' + _esc(_s.warnings) + '</th>' : '') + (x ? '<th>' + _esc(_s.techFouls) + '</th>' : '') + (o ? '<th>' + _esc(_s.onRecord) + '</th>' : '') + '</tr></thead><tbody>';
		for (let i = 0; i < 10; ++i)
		{
			let p = _game.players[i];
			let death = _deathOf(p);
			html += '<tr id="ge-drow-' + (i + 1) + '" class="role-' + _role(p) + (death.dead ? ' is-out' : '') + '"><td class="num"><b>' + (i + 1) + '</b></td><td>' + _esc(isString(p.name) ? p.name : '') + ' ' + _roleHtml(_role(p)) + '</td>';
			if (d)
			{
				if (!u && !t)
				{
					html += '<td><input type="checkbox"' + (death.dead ? ' checked' : '') + ' onchange="gameEditor.setDied(' + i + ', this.checked)"></td>';
				}
				if (u)
				{
					html += '<td>' + _roundSelect('gameEditor.setDeathRound(' + i + ', this.value)', death.round, _s.alive) + '</td>';
				}
				if (t)
				{
					html += '<td><select onchange="gameEditor.setDeathType(' + i + ', this.value)"><option value="">' + _esc(_s.alive) + '</option>';
					for (const type of _deathTypes)
					{
						html += '<option value="' + type + '"' + (death.type == type ? ' selected' : '') + '>' + _esc(_s.deathTypes[type]) + '</option>';
					}
					html += '</select></td>';
				}
				if (c)
				{
					html += '<td>' + (death.dead && death.type != 'day' && death.type != 'night' && isSet(p.death) && typeof p.death == 'object' ? _timeHtml('d.' + i, death.time) : '') + '</td>';
				}
			}
			html += (w ? '<td>' + _foulsHtml(i, 'warnings', 4) + '</td>' : '') + (x ? '<td>' + _foulsHtml(i, 'techFouls', 2) + '</td>' : '') + (o ? '<td>' + _recordHtml(i) + '</td>' : '');
			html += '</tr>';
		}
		html += '</tbody></table></div>';
		$('#ge-deaths').html(html);
		_markIssues();
	}

	//-------------------------------------------------------------------------------------------------
	// checking and saving
	//-------------------------------------------------------------------------------------------------

	// Posted without the waiter of the site: a check after every change must not show the spinner, nor an
	// error in a dialog - what is wrong is shown on the page.
	function _post(op, params, onSuccess, onError)
	{
		params.op = op;
		params.game_id = _data.gameId;
		$.post('api/ops/game.php', params, function(text)
		{
			let obj = null;
			try
			{
				obj = jQuery.parseJSON(text);
			}
			catch (e)
			{
				obj = { error: '' + text };
			}
			if (obj == null || isSet(obj.login))
			{
				obj = { error: isSet(obj) && obj != null && isSet(obj.login) ? obj.login : 'Unknown error' };
			}
			if (isString(obj.error))
			{
				if (isFunction(onError))
				{
					onError(obj.error);
				}
				else
				{
					dlg.error(obj.error);
				}
			}
			else
			{
				onSuccess(obj);
			}
		}, 'text').fail(function(xhr)
		{
			let message = xhr.status + ' ' + xhr.statusText;
			if (isFunction(onError))
			{
				onError(message);
			}
			else
			{
				dlg.error(message);
			}
		});
	}

	function _changed(renderAll)
	{
		_dirty = true;
		if (renderAll)
		{
			_renderFeatures();
			_renderGame();
			_renderPlayers();
			_renderRounds();
			_renderDeaths(true);
		}
		if (_checkTimer != null)
		{
			clearTimeout(_checkTimer);
		}
		_checking = true;
		_renderState();
		_checkTimer = setTimeout(_check, 300);
	}

	function _check()
	{
		_checkTimer = null;
		let seq = ++_checkSeq;
		_checking = true;
		_renderState();
		_post('check', { json: JSON.stringify(_game) }, function(obj)
		{
			if (seq != _checkSeq)
			{
				return;
			}
			_checking = false;
			_issues = isArray(obj.issues) ? obj.issues : [];
			_info = isSet(obj.info) ? obj.info : null;
			_renderInfo();
			_renderRounds();
			_renderDeaths();
			_renderState();
		},
		function(message)
		{
			if (seq != _checkSeq)
			{
				return;
			}
			_checking = false;
			_issues = [message];
			_renderState();
		});
	}

	// What the editor itself can say is wrong, beside what the site says: a bonus given here needs a comment on
	// why, as when it is given in the game (see set_bonus_op() in api/ops/game.php). The site saves bonuses
	// without comments - the games from other sites have them - so the ones the game came with are left alone.
	function _ownIssues()
	{
		let issues = [];
		for (let i = 0; i < 10; ++i)
		{
			let p = _game.players[i];
			let b = _bonusOf(p);
			if ((b.points == 0 && b.title == '') || (isSet(p.comment) && p.comment != ''))
			{
				continue;
			}
			let was = _data.game.players[i];
			let wasBonus = _bonusOf(was);
			if (b.points != wasBonus.points || b.title != wasBonus.title || (isSet(was.comment) && was.comment != ''))
			{
				issues.push(_s.bonusNoComment.replace('[0]', i + 1));
			}
		}
		let numIssue = _numIssue();
		if (numIssue != null)
		{
			issues.push(numIssue);
		}
		return issues;
	}

	function _allIssues()
	{
		return _ownIssues().concat(_issues);
	}

	function _renderInfo()
	{
		let hint = '';
		if (_info != null && _info.winnerKnown)
		{
			if (_info.winner == 'civ')
			{
				hint = _s.byWhoIsLeft.replace('[0]', _s.townWon);
			}
			else if (_info.winner == 'maf')
			{
				hint = _s.byWhoIsLeft.replace('[0]', _s.mafiaWon);
			}
			else
			{
				hint = _s.notOver;
			}
		}
		$('#ge-winner-hint').text(hint);
	}

	// What an issue is about is marked: the rows of the players it names, the rounds and the nights it names.
	function _markIssues()
	{
		$('#ge-players tr, #ge-deaths tr, #ge-rounds .ge-round').removeClass('ge-bad');
		for (const issue of _allIssues())
		{
			let re = /[Pp]layer (\d+)/g;
			let m;
			while ((m = re.exec(issue)) != null)
			{
				$('#ge-row-' + m[1] + ', #ge-drow-' + m[1]).addClass('ge-bad');
			}
			re = /(?:[Rr]ound|[Nn]ight|[Dd]ay) (\d+)/g;
			while ((m = re.exec(issue)) != null)
			{
				$('#ge-round-' + m[1]).addClass('ge-bad');
			}
		}
	}

	// The status beside the save button stays on the screen (see .ge-actions in site.css): when the game can not
	// be saved it says why - the first issue - and leads to all of them, which are on top of the page.
	function _renderState()
	{
		let issues = _allIssues();
		let html = '';
		let status = $('#ge-status').removeClass('is-bad').off('click');
		if (_checking)
		{
			status.text(_s.checking);
		}
		else if (issues.length == 0)
		{
			status.text(_dirty ? _s.noIssues : '');
		}
		else
		{
			status.text(issues[0] + (issues.length > 1 ? ' ' + _s.andMore.replace('[0]', issues.length - 1) : '')).addClass('is-bad').on('click', function()
			{
				$('html, body').animate({ scrollTop: Math.max(0, $('#ge-issues').offset().top - 90) }, 300);
			});
		}
		if (issues.length > 0)
		{
			html = '<p>' + _esc(_s.issues) + '</p><ul>';
			for (const issue of issues)
			{
				html += '<li>' + _esc(issue) + '</li>';
			}
			html += '</ul>';
		}
		$('#ge-issues').html(html).toggle(issues.length > 0);
		$('#ge-save').prop('disabled', _checking || !_dirty || issues.length > 0);
		_markIssues();
	}

	this.save = function()
	{
		if (_checking || _allIssues().length > 0)
		{
			return;
		}
		json.post('api/ops/game.php', { op: 'change', game_id: _data.gameId, json: JSON.stringify(_game) }, function(obj)
		{
			_dirty = false;
			let view = function() { window.location.href = 'view_game.php?id=' + _data.gameId; };
			if (obj.rebuild_ratings)
			{
				dlg.info(_s.ratingsRebuilt, _s.saved, null, view);
			}
			else
			{
				view();
			}
		});
	}

	this.editJson = function()
	{
		let open = function()
		{
			dlg.form('form/game_raw_edit.php?game_id=' + _data.gameId, function()
			{
				_dirty = false;
				refr();
			}, 1200);
		};
		if (_dirty)
		{
			dlg.yesNo(_s.jsonWarning, null, null, open);
		}
		else
		{
			open();
		}
	}

	this.init = function(data)
	{
		_data = data;
		_s = data.strings;
		_game = structuredClone(data.game);
		_renderFeatures();
		_renderGame();
		_renderPlayers();
		_renderRounds();
		_renderDeaths(true);
		_check();
		window.addEventListener('beforeunload', function(e)
		{
			if (_dirty)
			{
				e.preventDefault();
				e.returnValue = _s.unsaved;
				return _s.unsaved;
			}
		});
	}
}
