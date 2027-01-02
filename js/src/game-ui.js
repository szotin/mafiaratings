var _renderCallback = null;
var _cofigurableFeatures = "agslvkno";
var _settingsFlags = 0;
// What the site last said when it would not take a save, so that it is said once rather than
// once a second for as long as it goes on. Forgotten again as soon as a save gets through.
var _lastSaveRefusal = null;
// Set while the question about the game having been taken over is on the screen, so that a
// refusal arriving every second does not stack one dialog on top of another.
var _takenDialog = false;
// The table this screen was opened on. A save takes these out of the game it is saving, but a
// load the site refused leaves no game to take them out of, and the offer to take it back has
// to name a table either way. Set by uiStart().
var _openedEventId = 0;
var _openedTableNum = 0;
var _openedGameNum = 0;

//-----------------------------------------------------------
// Private API. Don't use it outside of this file.
//-----------------------------------------------------------
function _uiOption(value, current, text)
{
	if (value == current)
	{
		return '<option value="' + value + '" selected>' + text + '</option>';
	}
	return '<option value="' + value + '">' + text + '</option>';
}

function _uiPlayerTitle(index)
{
	let name = game.players[index].name;
	let result = '' + (index + 1);
	if (isSet(name) && name.length > 0)
		result += ' (' + name + ')';
	return result;
}

function _uiGenerateNoms()
{
	let noms = gameGetNominees();
	let nomsStr = '';
	let delim = '';
	for (const n of noms)
	{
		nomsStr += delim + n;
		delim = ', ';
	}
	return nomsStr ? l('ShowNoms', nomsStr) : nomsStr;
}

function _uiShowOnRecordButtons()
{
	if (gameCanLeaveOnRecord())
	{
		let player = game.players[game.time.speaker - 1];
		let record = [];
		if (isSet(player.record) && player.record.length > 0)
		{
			let r = player.record[player.record.length - 1];
			if (
				r.time == game.time.time && r.round == game.time.round &&
				(!isSet(game.time.votingRound) || !isSet(r.votingRound) || game.time.votingRound == r.votingRound))
			{
				record = r.record;
			}
		}
		game.players.forEach(function(p,i)
		{
			let n = i + 1;
			let checked = 0;
			for (const r of record)
			{
				if (r == n)
					checked = 1;
				else if (r == -n)
					checked = -1;
			}
			$('#controlx'+i).html(
				'<button class="icon" onclick="gameSetOnRecord(' +  n + ')" title="' + l('RecordCiv', n) + '"' + (checked > 0 ? ' checked' : '') + '><img class="role-icon" src="images/civ.png"></button>' +
				'<button class="icon" onclick="gameSetOnRecord(-' + n + ')" title="' + l('RecordMaf', n) + '"' + (checked < 0 ? ' checked' : '') + '><img class="role-icon" src="images/maf.png"></button>');
		});
	}
}

function _uiNominate(playerIndex)
{
	gameChangeNomination(playerIndex, parseInt($('#nominated' + playerIndex).val()) - 1);
}

function _uiShoot(shooter)
{
	gameShoot($('#shot' + shooter).val(), shooter);
}

// A line icon of the site's set by its name. The table is drawn here rather than in PHP, so the page
// hands the drawings over in gameIcons - see js() in game.php.
function _uiIcon(name)
{
	return (typeof gameIcons != 'undefined' && gameIcons[name]) ? gameIcons[name] : '';
}

// The button of a warning or of a technical foul, with what the player was given on it: the marks, then
// the picture. There is a place for each mark that can be given, so the button is as wide with none as
// with all of them, and the marks stand against the picture. They turn red when one more takes the
// player away from the table - the third warning, the first technical foul. Away from the table it can not
// be pressed, but it is there all the same, with marks or without: every player who left looks the same.
function _uiFoulButton(index, given, max, action, icon, title, atTable)
{
	let count = isSet(given) ? given.length : 0;
	let marks = '';
	for (let i = 0; i < max; ++i)
	{
		marks += '<span>' + (i >= max - count ? '✔' : '') + '</span>';
	}
	let attrs = atTable ? ' onclick="' + action + '(' + index + ')"' : ' disabled';
	return '<button class="icon foul foul-' + icon + (count >= max - 1 ? ' last' : '') + '"' + attrs + ' title="' + title + '"><b>' + marks + '</b>' + _uiIcon(icon) + '</button>';
}

// Where the table of the players does not fit in the window and scrolls (see game_look.css), the row
// the game is at - the one speaking, the one voted on, the ones of the night - is brought into view
// when the game moves on. Only then: a referee who has scrolled away to give somebody a warning is
// not pulled back by every click. The head and the foot of the table stay at its edges, so the row
// has to be clear of them.
function _uiShowMarked()
{
	let row = $('#players tr.day-mark, #players tr.night-mark').get(0);
	let box = row ? row.closest('.game-table') : null;
	if (!box || box.scrollHeight <= box.clientHeight)
	{
		return;
	}
	let r = row.getBoundingClientRect();
	let b = box.getBoundingClientRect();
	let head = $('#head').get(0);
	let foot = $('#r-1').get(0);
	let top = b.top + (head ? head.getBoundingClientRect().height : 0);
	let bottom = b.bottom - (foot ? foot.getBoundingClientRect().height : 0);
	let by = 0;
	if (r.top < top)
	{
		by = r.top - top;
	}
	else if (r.bottom > bottom)
	{
		by = r.bottom - bottom;
	}
	if (by != 0)
	{
		box.scrollBy({ top: by, behavior: 'smooth' });
	}
}

// Where the table is wider than its box - a phone - it is made to fit in two steps. First everything
// that can shrinks (g-tight): the list of a player, the timer, the buttons of a row. Only if that is
// not enough do the list of each player and the button that creates one give way (g-narrow), and the
// button with the man stays: whoever sits there is chosen with it. That second step never comes on the
// first screen, where the players are entered and the lists are what the referee works with. The table
// is measured whole each time, so it gets back what it gave up once there is room for it.
function _uiFitWidth()
{
	let box = $('.game-table').get(0);
	let table = $('#players');
	if (!box)
	{
		return;
	}
	table.removeClass('g-tight g-narrow');
	if (box.scrollWidth <= box.clientWidth + 1)
	{
		return;
	}
	table.addClass('g-tight');
	if (isSet(game.time) && box.scrollWidth > box.clientWidth + 1)
	{
		table.addClass('g-narrow');
	}
}

function _uiRender(resetTimer)
{
	voiceOnChange(); // says aloud what has just happened, if the voice is on - see game-voice.js
	musicOnChange(); // the music starts and stops with the night and the pauses - see game-music.js

	let timerTime = 60;
	let timerNeeded = true;
	let html = '<option value="0"></option>';
	for (let i in regs)
	{
		let r = regs[i];
		html += '<option value="' + r.id + '">' + r.name + '</option>';;
	}
	
	let dStyle = gameIsNight() ? 'night-' : 'day-';
	let eStyle = dStyle + 'empty';

	$('#r-1').removeClass().addClass(eStyle);
	$('#head').removeClass().addClass(eStyle);
	for (let i = 0; i < 10; ++i)
	{
		let player = game.players[i];
		$('#r' + i).removeClass().addClass(dStyle + (isSet(game.players[i].death) ? 'dead' : 'alive'));
		$('#num' + i).removeClass();
		$('#panel' + i).html('').removeClass();
		$('#control' + i).html('').removeClass();
		$('#controlx' + i).html('').removeClass();
		$('#player' + i).html(html).val(player.id ? player.id : 0);
		
		let atTable = gameIsPlayerAtTheTable(i);
		let techRule = gameGetRule(/*RULES_TECH_FAUL*/12) == /*RULES_TECH_FAUL_YES*/1;
		let warned = isSet(player.warnings) && player.warnings.length > 0;
		let fouled = isSet(player.techFouls) && player.techFouls.length > 0;
		let btnsHtml = '';
		// Somebody who left the table keeps what they were given in sight, on buttons that cannot be
		// pressed - everybody who left, with marks on them or none; the place of the button of the other
		// actions stays, so that the marks stand in their columns. Before the game nobody is at the table
		// (gameIsPlayerAtTheTable()), and nobody has left it either: no buttons then, unless given something.
		if (isSet(game.time) || warned || fouled)
		{
			btnsHtml = _uiFoulButton(i, player.warnings, 4, 'gamePlayerWarning', 'warn', l('Warn'), atTable);
			if (techRule || fouled)
			{
				btnsHtml += _uiFoulButton(i, player.techFouls, 2, 'gamePlayerTechFoul', 'tech-foul', l('TechFoul'), atTable);
			}
			btnsHtml += '<button class="icon more"' + (atTable ? ' onclick="uiPlayerActions(' + i + ')"' : ' style="visibility:hidden" disabled') + '>' + _uiIcon('dots') + '</button>';
		}
		$('#btns-' + i).html(btnsHtml);
	}

	let status = '';
	let control1Html = '';
	let statusTitle = ''; // which day or night it is, said above the hint rather than beside the buttons
	let nomsStr = '';
	let noms = null;
	if (!isSet(game.time))
	{
		status = l('StartGame');
		if (_settingsFlags & 16/*GAME_SETTINGS_RANDOMIZE_SEATING*/)
		{
			control1Html = '<button class="day-vote" onclick="gameRandomizeSeats()">' + l('RandSeats') + '</button>';
		}
		timerNeeded = false;
	}
	else
	{
		let info = 'Day';
		switch (game.time.time)
		{
		case 'start':
			info = 'Night0'; // the roles are given out at night 0, which is how the rows are drawn too (gameIsNight())
			status = l('AssignRoles');
			timerNeeded = false;
			control1Html = '<button class="day-vote" onclick="gameGenerateRoles()">' + l('GenRoles') + '</button>';
			for (let i = 0; i < 10; ++i)
			{
				let p = game.players[i];
				let r = isSet(p.role) ? p.role : 'civ';
				$('#controlx' + i).html(
					'<button class="night-char" id="role-' + i + '-civ" onclick="uiSetRole(' + i + ', \'civ\')"><img class="role-icon" src="images/civ.png"></button>' +
					'<button class="night-char" id="role-' + i + '-sheriff" onclick="uiSetRole(' + i + ', \'sheriff\')" title="' + l('sheriff') + '"><img class="role-icon" src="images/sheriff.png"></button>' +
					'<button class="night-char" id="role-' + i + '-maf" onclick="uiSetRole(' + i + ', \'maf\')" title="' + l('mafia') + '"><img class="role-icon" src="images/maf.png"></button>' +
					'<button class="night-char" id="role-' + i + '-don" onclick="uiSetRole(' + i + ', \'don\')" title="' + l('don') + '"><img class="role-icon" src="images/don.png"></button>');
				$('#panel' + i).html(
					'<select id="role-' + i + '" style="width:100px;" onchange="uiSetRole(' + i + ')">' +
					_uiOption('civ', r, '') +
					_uiOption('sheriff', r, l('sheriff')) +
					_uiOption('maf', r, l('mafia')) +
					_uiOption('don', r, l('don')) +
					'</select>');
				$('#role-' + i + '-' + r).attr('checked', '');
			}
			break;
		case 'arrangement':
			status = l('Arrange');
			for (let i = 0; i < 10; ++i)
			{
				let player = game.players[i];
				let role = isSet(player.role) ? player.role : 'civ';
				$('#panel' + i).html(
					'<button class="night-char" id="arr-' + i + '-x" onclick="uiArrangePlayer(' + i + ', 0)">x</button>' +
					'<button class="night-char" id="arr-' + i + '-1" onclick="uiArrangePlayer(' + i + ', 1)">1</button>' +
					'<button class="night-char" id="arr-' + i + '-2" onclick="uiArrangePlayer(' + i + ', 2)">2</button>' +
					'<button class="night-char" id="arr-' + i + '-3" onclick="uiArrangePlayer(' + i + ', 3)">3</button>');
				$('#control' + i).html(
					'<select id="arr-' + i + '" onchange="uiArrangePlayer(' + i + ')" style="width:120px;">' +
					_uiOption(0, 0, '') +
					_uiOption(1, 0, l('ArrNight', 1)) +
					_uiOption(2, 0, l('ArrNight', 2)) +
					_uiOption(3, 0, l('ArrNight', 3)) +
					'</select>');
					
				if (_settingsFlags & 4/*GAME_SETTINGS_CHANGE_ROLES_IN_ARRANGEMENT*/)
				{
					$('#controlx' + i).html(
						'<button class="night-char" id="role-' + i + '-civ" onclick="uiSetRole(' + i + ', \'civ\')"><img class="role-icon" src="images/civ.png"></button>' +
						'<button class="night-char" id="role-' + i + '-sheriff" onclick="uiSetRole(' + i + ', \'sheriff\')" title="' + l('sheriff') + '"><img class="role-icon" src="images/sheriff.png"></button>' +
						'<button class="night-char" id="role-' + i + '-maf" onclick="uiSetRole(' + i + ', \'maf\')" title="' + l('mafia') + '"><img class="role-icon" src="images/maf.png"></button>' +
						'<button class="night-char" id="role-' + i + '-don" onclick="uiSetRole(' + i + ', \'don\')" title="' + l('don') + '"><img class="role-icon" src="images/don.png"></button>');
				}
				if (isSet(player.arranged) && player.arranged > 0)
				{
					$('#arr-' + i + '-' + player.arranged).attr('checked', '');
				}
				$('#arr-' + i).val(player.arranged);
				
				if (player.role == 'maf')
				{
					$('#num' + i).addClass('night-mark');
				}
				else if (player.role == 'don')
				{
					$('#r' + i).removeClass().addClass('night-mark');
				}
				$('#role-' + i + '-' + role).attr('checked', '');
			}
			info = 'Night0';
			break;
		case 'relaxed sitting':
			status = l('RelaxedSitting');
			if (_settingsFlags & 4/*GAME_SETTINGS_CHANGE_ROLES_IN_ARRANGEMENT*/)
			{
				for (let i = 0; i < 10; ++i)
				{
					let player = game.players[i];
					let role = isSet(player.role) ? player.role : 'civ';
					$('#controlx' + i).html(
						'<button class="night-char" id="role-' + i + '-civ" onclick="uiSetRole(' + i + ', \'civ\')"><img class="role-icon" src="images/civ.png"></button>' +
						'<button class="night-char" id="role-' + i + '-sheriff" onclick="uiSetRole(' + i + ', \'sheriff\')" title="' + l('sheriff') + '"><img class="role-icon" src="images/sheriff.png"></button>' +
						'<button class="night-char" id="role-' + i + '-maf" onclick="uiSetRole(' + i + ', \'maf\')" title="' + l('mafia') + '"><img class="role-icon" src="images/maf.png"></button>' +
						'<button class="night-char" id="role-' + i + '-don" onclick="uiSetRole(' + i + ', \'don\')" title="' + l('don') + '"><img class="role-icon" src="images/don.png"></button>');
					$('#role-' + i + '-' + role).attr('checked', '');
				}
			}
			timerTime = 20;
			info = 'Night0';
			break;
		case 'night kill speaking':
			$('#r' + (game.time.speaker - 1)).removeClass().addClass('day-mark');
			let p = game.players[game.time.speaker - 1];
			status = l('GoodMorning') +
				' ' + l('NightKill', _uiPlayerTitle(game.time.speaker - 1), l('Killed')) +
				' ' + l('LastSpeech') +
				l('NextFloor', _uiPlayerTitle(gameWhoSpeaksFirst()))
			if (game.time.round == 1 && gameGetRule(/*RULES_LEGACY*/9) != /*RULES_LEGACY_NO*/1 && gameGetNumPlayers() > 7)
			{
				for (var i = 0; i < 10; ++i)
				{
					let p = game.players[i];
					var c = $('#control' + i);
					html = '<button class="day-vote" onclick="gameSetLegacy(' + i + ')"';
					if (gameIsInLegacy(i))
					{
						html += ' checked';
					}
					html += '> ' + l('guess', i + 1) + '</button>';
					c.html(html);
				}
				control1Html = '<button class="day-vote" onclick="gameSetLegacy(-1)">' + l('noGuess') + '</button>';
			}
			_uiShowOnRecordButtons();
			break;
		case 'speaking':
			let player = game.players[game.time.speaker - 1];
			let r = gameGetRule(/*RULES_3_WARNINGS*/11);
			if (r == /*RULES_3_WARNINGS_NO*/2 ||
				!isSet(player.warnings) || 
				player.warnings.length != 3 || 
				(game.time.round != 0 &&
				gameCompareTimes(player.warnings[2], { time: game.time.time, speaker: game.time.speaker, round: game.time.round - 1 }) < 0))
			{
				status = l('Speaking', _uiPlayerTitle(game.time.speaker - 1));
			}
			else if (r == /*RULES_3_WARNINGS_SHORT_SPEECH*/1 || gamePlayersCount() <= 4)
			{
				status = l('SpeakingShort', _uiPlayerTitle(game.time.speaker - 1));
				timerTime = 30;
			}
			else
			{
				status = l('MissingSpeech', _uiPlayerTitle(game.time.speaker - 1));
				timerTime = 0;
			}
			
			let n = gameNextSpeaker();
			if (n >= 0)
			{
				status += ' ' + l('NextFloor', _uiPlayerTitle(n));
			}
			else
			{
				status += ' ' + l('NextVoting');
			}
			
			_uiShowOnRecordButtons();
			
			if (!gameIsVotingCanceled())
			{
				let noNom = true;
				for (let i = 0; i < 10; ++i)
				{
					let p = game.players[i];
					if (!isSet(p.death))
					{
						let c = $('#control' + i);
						let n = gameIsPlayerNominated(i);
						if (n == 1)
						{
							c.addClass('day-grey');
							// as large as the buttons of the others, so that it stands in the middle of their column
							c.html('<button class="day-vote nominated" disabled>' + l('Nominated', i + 1) + '</button>');
						}
						else
						{
							html = '<button class="day-vote" onclick="gameNominatePlayer(' + i + ')"';
							
							if (n == 2)
							{
								html += ' checked';
								noNom = false;
							}
							html += '>' + l('Nominate', i + 1) + '</button>';
							c.html(html);
						}
					}
				}
				html = '<button class="day-vote" onclick="gameNominatePlayer(-1)"';
				if (noNom)
					html += ' checked';
				html += '>' + l('NoNom') + '</button>';
				control1Html = html;
			}
			$('#r' + (game.time.speaker - 1)).removeClass().addClass('day-mark');
			nomsStr = _uiGenerateNoms();
			break;
		case 'voting start':
			nomsStr = _uiGenerateNoms();
			status = l('VotingStart', nomsStr);
			timerNeeded = false;
			html = _uiOption(0, 0, '');
			for (let i = 0; i < 10; ++ i)
			{
				let p = game.players[i];
				if (!isSet(p.death))
				{
					html += _uiOption(i + 1, 0, i + 1);
				}
			}
			for (let i = 0; i < 10; ++ i)
			{
				let p = game.players[i];
				if (!isSet(p.death))
				{
					// The list alone, its words only a hint: on a phone "Nominated:" before it left the
					// list no room.
					$('#control' + i).html('<center><select id="nominated' + i + '" title="' + l('HasNom') + '" onclick="_uiNominate(' + i + ')">' + html + '</select></center>');
					if (isSet(p.nominating) && game.time.round < p.nominating.length && p.nominating[game.time.round] != null)
					{
						$('#nominated' + i).val(p.nominating[game.time.round]);
					}
				}
			}
			break;
		case 'voting':
			noms = gameGetNominees();
			if (isSet(game.time.nominee))
			{
				timerNeeded = false;
				let index = 0;
				for (let i = 0; i < noms.length; ++i)
				{
					$('#panel' + (noms[i] - 1)).html('<center>' + gameGetVotesCount(noms[i]) + '</center>').addClass('day-mark');
					if (noms[i] == game.time.nominee)
					{
						index = i;
					}
				}
				$('#r' + (game.time.nominee - 1)).removeClass().addClass('day-mark');
				
				let chState = '';
				if (index < noms.length - 1)
				{
					status = l('Voting',
						_uiPlayerTitle(noms[index] - 1),
						_uiPlayerTitle(noms[index + 1] - 1));
				}
				else
				{
					status = l('VotingLast', _uiPlayerTitle(noms[index] - 1));
					chState = ' checked';
				}
				
				for (let i = 0; i < 10; ++i)
				{
					let player = game.players[i];
					if (!isSet(player.death))
					{
						let vote = 0;
						if (isSet(player.voting) && game.time.round < player.voting.length)
						{
							let v = player.voting[game.time.round];
							if (isArray(v) && game.time.votingRound < v.length)
							{
								vote = v[game.time.votingRound];
							}
							else if (isNumber(v))
							{
								vote = v;
							}
						}
						
						if (vote == game.time.nominee)
						{
							$('#control' + i).html('<button class="day-vote" onclick="uiVote(' + i + ')" checked>' + l('vote', i + 1, game.time.nominee) + '</button>');
						}
						else
						{
							let j = 0;
							for (; j < index; ++j)
							{
								if (noms[j] == vote)
								{
									break;
								}
							}
							if (j == index)
							{
								$('#control' + i).html('<button class="day-vote" onclick="uiVote(' + i + ')" ' + chState + '>' + l('vote', i + 1, game.time.nominee) + '</button>');
							}
						}
					}
				}
				
				control1Html = 
					'<button class="day-half-vote" onclick="gameVoteAll(1)">' + l('voteAll', game.time.nominee) + '</button>' +
					'<button class="day-half-vote" onclick="gameVoteAll(0)">' + l('voteNone', game.time.nominee) + '</button>';
			}
			else // isSet(game.time.speaker) should always be true
			{
				let index = 0;
				for (let i = 0; i < noms.length; ++i)
				{
					$('#panel' + (noms[i] - 1)).html('<center>' + gameGetVotesCount(noms[i]) + '</center>').addClass('day-mark');
					if (noms[i] == game.time.speaker)
					{
						index = i;
					}
				}
				$('#r' + (game.time.speaker - 1)).removeClass().addClass('day-mark');
				
				
				if (index == 0)
				{
					status = l('RepeatVoting', noms.length) + '<br>'
				}
				status += l('Speaking', _uiPlayerTitle(noms[index] - 1)) + ' ';
				if (index < noms.length - 1)
				{
					status += l('NextFloor', _uiPlayerTitle(noms[index + 1] - 1));
				}
				else
				{
					status += l('NextVoting');
				}
				
				_uiShowOnRecordButtons();
				timerTime = 30;
			}
			nomsStr = _uiGenerateNoms();
			break;
		case 'voting kill all':
			status = l('KillAll');
			timerNeeded = false;
			noms = gameGetNominees();
			for (let i = 0; i < noms.length; ++i)
			{
				$('#panel' + (noms[i] - 1)).html('<center>' + gameGetVotesCount(noms[i]) + '</center>').addClass('day-mark');
			}
			for (let i = 0; i < 10; ++i)
			{
				let player = game.players[i];
				if (!isSet(player.death))
				{
					let checked = player.voting[game.time.round][game.time.votingRound];
					$('#control' + i).html('<button class="day-vote" onclick="gameVoteToKillAll(' + i + ')"' + (checked ? ' checked' : '') + '>' + (checked ? l('yes') : l('no')) + '</button>');
				}
			}
			control1Html = 
				'<button class="day-half-vote" onclick="gameAllVoteToKillAll(true)">' + l('voteAll', game.time.nominee) + '</button>' +
				'<button class="day-half-vote" onclick="gameAllVoteToKillAll(false)">' + l('voteNone', game.time.nominee) + '</button>';
			break;
		case 'day kill speaking':
			noms = gameGetVotingWinners();
			for (let nom of noms)
			{
				$('#panel' + (nom - 1)).addClass('day-mark');
			}
			$('#r' + (game.time.speaker - 1)).removeClass().addClass('day-mark');
			
			status = l('DayKill', _uiPlayerTitle(game.time.speaker - 1)) + ' ';
			if (isSet(game.players[game.time.speaker - 1].death))
			{
				status += l('LastSpeech');
			}
			else
			{
				status += l('Speech');
			}
			_uiShowOnRecordButtons();
			break;
		case 'night start':
			status = l('NightStart');
			timerNeeded = false;
			info = 'Night';
			break;
		case 'shooting':
			let shots = gameGetShots();
			status = l('Shooting');
			timerNeeded = false;
			html = ')"><option value="-1"></option>';
			for (let i = 0; i < 10; ++i)
			{
				let p = game.players[i];
				if (!isSet(p.death))
				{
					html += '<option value="' + i + '">' + _uiPlayerTitle(i) + '</option>';
					var str = '<button class="night-char" onclick="gameShoot(' + i + ')">x</button>';
					for (let j = 0; j < shots.length; ++j)
					{
						let s = shots[j];
						str += '<button class="night-char"';
						if (s[1] == i)
						{
							str += ' checked';
						}
						str += ' onclick="gameShoot(' + i + ', ' + s[0] + ')">' + (s[0] + 1) + '</button>';
					}
					$('#panel' + i).html(str);
					if (isSet(p.role))
					{
						if (p.role == 'maf')
						{
							$('#num' + i).addClass('night-mark');
						}
						else if (p.role == 'don')
						{
							$('#r' + i).removeClass().addClass('night-mark');
						}
					}
				}
			}
			html += '</select>';
			for (let i = 0; i < shots.length; ++i)
			{
				$('#control' + shots[i][0]).html('<select id="shot' + shots[i][0] + '" onchange="_uiShoot(' + shots[i][0] + html);
				$('#shot' + shots[i][0]).val(shots[i][1]);
			}
			info = 'Night';
			break;
		case 'don':
			if (gameIsDonAlive())
			{
				status = l('DonCheck');
				let n = true;
				for (let i = 0; i < 10; ++i)
				{
					let p = game.players[i];
					if (!isSet(p.don))
					{
						$('#control' + i).html('<button class="night-vote" onclick="gameDonCheck(' + i + ')"> ' + l('Check', i + 1) + '</button>');
					}
					else if (p.don == game.time.round)
					{
						let a = isSet(p.role) && p.role == 'sheriff' ? 'yes' : 'no';
						$('#control' + i).html('<button class="night-vote" onclick="gameDonCheck(' + i + ')" checked> ' + l(a) + '</button>');
						n = false;
					}
					if (isSet(p.role) && p.role == 'don')
					{
						$('#r' + i).removeClass().addClass('night-mark');
					}
				}
				control1Html = '<button class="day-vote" onclick="gameDonCheck(-1)"' + (n ? ' checked' : '') + '> ' + l('NoCheck') + '</button>';
			}
			else
			{
				status = l('NoDon');
			}
			timerNeeded = false;
			info = 'Night';
			break;
		case 'sheriff':
			if (gameIsSheriffAlive())
			{
				status = l('SheriffCheck');
				let n = true;
				for (let i = 0; i < 10; ++i)
				{
					let p = game.players[i];
					if (!isSet(p.sheriff))
					{
						$('#control' + i).html('<button class="night-vote" onclick="gameSheriffCheck(' + i + ')"> ' + l('Check', i + 1) + '</button>');
					}
					else if (p.sheriff == game.time.round)
					{
						let a = isSet(p.role) && (p.role == 'maf' || p.role == 'don') ? 'yes' : 'no';
						$('#control' + i).html('<button class="night-vote" onclick="gameSheriffCheck(' + i + ')" checked> ' + l(a) + '</button>');
						n = false;
					}
					if (isSet(p.role) && p.role == 'sheriff')
					{
						$('#r' + i).removeClass().addClass('night-mark');
					}
				}
				control1Html = '<button class="day-vote" onclick="gameSheriffCheck(-1)"' + (n ? ' checked' : '') + '> ' + l('NoCheck') + '</button>';
			}
			else
			{
				status = l('NoSheriff');
			}
			timerNeeded = false;
			info = 'Night';
			break;
		case 'night end':
			status = l('NightEnd');
			timerNeeded = false;
			info = 'Night';
			break;
		case 'end':
			if (game.winner == 'maf')
			{
				status = l('MafWin');
			}
			else if (game.winner == 'civ')
			{
				status = l('CivWin');
			}
			else
			{
				status = l('Tie');
			}
			status = '<h3>' + status + '</h3>' + l('Finish');
			timerNeeded = false;
			info = 'Day';
			control1Html = '<button class="extra-pts" onclick="uiViewGame()"> ' + l('ViewGame') + '</button>'
			for (let i = 0; i < 10; ++i)
			{
				let player = game.players[i];
				$('#r' + i).removeClass().addClass(dStyle + 'alive');
				html = '<center>';
				switch (player.role)
				{
				case 'sheriff':
					html += '<img src="images/sheriff.png" class="role-icon" title="' + l('sheriff') + '">';
					break
				case 'maf':
					html += '<img src="images/maf.png" class="role-icon" title="' + l('mafia') + '">';
					break
				case 'don':
					html += '<img src="images/don.png" class="role-icon" title="' + l('don') + '">';
					break
				}
				$('#panel' + i).html(html + '</center>').removeClass();
				$('#control' + i).html('<button class="extra-pts" onclick="uiBonusPoints(' + i + ')"> ' + l('ExtraPoints', i + 1) + '</button>').removeClass();
						
				html = '<table width="100%" class="transp"><tr';
				if (player.comment)
				{
					html += ' title="' + player.comment + '"';
				}
				html += '>';
				if (isSet(player.legacy))
				{
					let leg = '';
					let dlm = '';
					for (let j = 0; j < player.legacy.length && j < 3; ++j)
					{
						leg += dlm + player.legacy[j];
						dlm = ', ';
					}
					html += '<td width="70">' + l('legacy', leg) + '</td>';
				}
				html += '<td align="right">';
				
				if (player.bonus)
				{
					let points = 0;
					let title = null;
					if (isArray(player.bonus))
					{
						for (let j = 0; j < player.bonus.length; ++j)
						{
							if (isNumber(player.bonus[j]))
							{
								points = player.bonus[j];
							}
							else
							{
								title = player.bonus[j];
							}
						}
					}
					else if (isNumber(player.bonus))
					{
						points = player.bonus;
					}
					else
					{
						title = player.bonus;
					}
					
					switch (title)
					{
					case 'bestPlayer':
						html += '<img src="images/best_player.png" width="24"></td>';
						break;
					case 'bestMove':
						html += '<img src="images/best_move.png" width="24"></td>';
						break;
					case 'worstMove':
						html += '<img src="images/worst_move.png" width="24"></td>';
						break;
					}
					html += '<td width="48" align="right">';
					if (points)
					{
						html += '<big><b>' + (points > 0 ? '+' : '') + points + '</b></big></td>';
					}
				}
				html += '</td></tr></table>';
				$('#controlx' + i).html(html);
			}
			break;
		}
		statusTitle = l(info, game.time.round);
	}
	
	$('#status-title').html(statusTitle);
	$('#status').html(status);
	$('#control-1').html(control1Html);
	$('#game-next').prop('disabled', !gameCanGoNext());
	$('#game-back').prop('disabled', !gameCanGoBack());
	$('#noms').html(nomsStr);
	
	if (resetTimer) // game time changed - timer has to be reset
	{
		timer.reset(timerTime);
		// Not while the game is paused: the referee moving it on during a pause is putting right
		// what the pause was about, and nobody is speaking.
		if (timerNeeded && (_settingsFlags & 2/*GAME_SETTINGS_START_TIMER*/) != 0 && !gameIsPaused())
		{
			timer.start();
		}
		_uiShowMarked();
	}
	_uiShowPause();
	_uiFitWidth();
	
	if (_renderCallback != null)
	{
		_renderCallback();
	}
}

function _uiErrorListener(type, message, data)
{
	console.log('Error: ' + message);
	if (data)
	{
		console.log(data);
	}
	
	switch (type)
	{
	case 0: // error getting data
		// A game that would not load because somebody took it over asks the same question as a
		// save that was refused for it. Nothing is pending here to carry the game on once it is
		// back, so the page is loaded again and the game comes up as it would have.
		var takenOnLoad = _takenFrom(data);
		if (takenOnLoad != null)
		{
			_uiGameTaken(takenOnLoad, refr);
		}
		else
		{
			// dlg.error(text, title, width, onClose)
			dlg.error(message);
		}
		break;
	case 1: // error setting data
		// A save the site refused is not the line coming and going: the game has been taken
		// over, or the number it is being written under has been played already. The little
		// picture in the corner says both in the same breath, and a moderator who reads it as
		// a bad line plays the game to the end and loses it - which is how a table came to
		// have two first games. State 3 is the site answering and saying no; 2 is the line.
		if (_connectionState == 3 && message != _lastSaveRefusal)
		{
			_lastSaveRefusal = message;
			// Having been taken over is the one refusal there is something to do about, so it
			// is put as a question rather than read out as an error.
			var takenBy = _takenFrom(data);
			if (takenBy != null)
			{
				_uiGameTaken(takenBy);
			}
			else
			{
				dlg.error(message);
			}
		}
		break;
	case 2: // version mismatch
		var _errorDialog = false;
		if (!_errorDialog)
		{
			_errorDialog = true;
			dlg.error(message, undefined, undefined, function()
			{
				_errorDialog = false;
				gameHardReload();
			});
		}
		break;
	}
}

// Who holds the game now, when a save was refused because somebody took it over, and null when
// it was refused for anything else. Read out of the answer rather than out of the message: the
// message is a sentence in whichever language this moderator reads, and a name cannot be picked
// out of one.
function _takenFrom(data)
{
	// What arrives here is the answer itself and not the text of it: http.waiter().error()
	// parses it before handing it on, and only leaves it as text when it will not parse. Both
	// are taken, because reading an object as though it were a string finds nothing in it and
	// says the game was refused for some other reason - which is how this went out once already.
	if (isString(data))
	{
		try
		{
			data = jQuery.parseJSON(data);
		}
		catch (err)
		{
			return null;
		}
	}
	return (data != null && isString(data.takenBy)) ? data.takenBy : null;
}

// The game was taken over while it was being run. Every save from here on is refused, so there
// is no carrying on as though nothing had happened: either it comes back, or this is not the
// screen to be sitting in front of. Saying no leads out to the list of tables, where the same
// offer stands - the game can still be taken back from there.
function _uiGameTaken(name, afterTakingBack)
{
	if (_takenDialog)
	{
		return;
	}
	_takenDialog = true;
	dlg.yesNo(l('GameTaken', name), undefined, undefined,
	function() // yes
	{
		json.post('api/ops/game.php',
			{ op: 'own_current', event_id: _openedEventId, table_num: _openedTableNum, game_num: _openedGameNum },
			function()
			{
				// A save that was turned down is still waiting, with everything played since in
				// it, and the next tick of the second sends it - so there the game carries on by
				// itself. A load that was turned down left nothing to carry on from, and what
				// comes in here loads the page again.
				_takenDialog = false;
				_lastSaveRefusal = null;
				if (isFunction(afterTakingBack))
				{
					afterTakingBack();
				}
			},
			function()
			{
				// Taking it back did not work either. Let the question be asked again rather
				// than leave the screen silent - the next refusal that reads differently will.
				_takenDialog = false;
			});
	},
	function() // no
	{
		goTo({game_num: undefined, demo: undefined});
	});
}

function _uiConnectionListener(state)
{
	// A save that got through says the last refusal is over with, so the next one is told
	// again even if it says the same thing.
	if (state == 0)
	{
		_lastSaveRefusal = null;
		_takenDialog = false;
	}

	let url = "images/connected.png";
	if (state == 1)
		url = "images/save.png";
	else if (state == 2)
		url = "images/disconnected.png";
	else if (state == 3)
		url = "images/warn.png";
	$('#saving-img').attr("src", url);
}

function _uiPlayerAction(num, action)
{
	let dlgId = dlg.curId();
	action(num);
	dlg.close(dlgId);
}

function _uiChangeNomination(num)
{
	let dlgId = dlg.curId();
	gameChangeNomination(num, parseInt($('#dlg-nominate').val()));
	dlg.close(dlgId);
}

function _uiNextRole(index, back)
{
	let p = game.players[index];
	if (!isSet(p.role) || p.role == 'civ')
	{
		uiSetRole(index, back ? 'don' : 'sheriff');
	}
	else if (p.role == 'sheriff')
	{
		uiSetRole(index, back ? 'civ' : 'maf');
	}
	else if (p.role == 'maf')
	{
		uiSetRole(index, back ? 'sheriff' : 'don');
	}
	else if (p.role == 'don')
	{
		uiSetRole(index, back ? 'maf' : 'civ');
	}
}

function _uiProceedKeyEvent(e)
{
	if (!dlg.onScreen() && !e.ctrlKey) // some referees use ctrl-number to switch between tabs, so we prevent any proceeding with ctrl
	{
		let code = e.keyCode;
		if (!timer._hidden)
		{
			if (code == /*space*/32)
			{
				timer.toggle();
				return true;
			}
			if (code == /*up*/38)
			{
				timer.inc(5);
				return true;
			}
			if (code == /*down*/40)
			{
				timer.inc(-5);
				return true;
			}
		}
		
		if (code == /*l*/76)
		{
			if (e.shiftKey)
			{
				console.log(JSON.stringify(game, undefined, 2));
			}
			else
			{
				console.log(game);
			}
			return true;
		}
		
		var index = -1;
		if (code >= /*1*/49 && code <= /*9*/57)
			index = code - /*1*/49;
		else if (code >= /*1*/97 && code <= /*9*/105)
			index = code - /*1*/97;
		else if (code == /*0*/48 || code == /*0*/96)
			index = 9;

		if (code == /*enter*/13 || code == /*right*/39)
		{
			uiNext();
			return true;
		}
		if (code == /*back*/8 || code == /*left*/37)
		{
			uiBack();
			return true;
		}
		if (code == /*b*/66)
		{
			uiBugReport();
			return true;
		}
		
		if (isSet(game.time))
		{
			if (index >= 0)
			{
				let exists = gameIsPlayerAtTheTable(index);
				if (e.shiftKey)
				{
					if (exists)
					{
						if (!e.altKey)
						{
							gamePlayerWarning(index);
						}
						else
						{
							uiPlayerActions(index);
						}
					}
					return true;
				}
				else if (e.altKey && isSet(game.time.speaker))
				{
					gameToggleOnRecord(index + 1);
					return true;
				}
				
				switch (game.time.time)
				{
				case 'start':
					if (exists)
						_uiNextRole(index, e.shiftKey);
					return true;
				case 'arrangement':
					if (exists)
						uiArrangePlayer(index, e.shiftKey ? 0 : 1);
					return true;
				case 'speaking':
					if (exists)
						gameNominatePlayer(gameIsPlayerNominated(index) == 2 ? -1 : index);
					return true;
				case 'voting':
					if (exists)
						uiVote(index);
					return true;
				case 'voting kill all':
					if (exists)
						gameVoteToKillAll(index);
					return true;
				case 'shooting':
					if (exists)
						gameShoot(index);
					return true;
				case 'don':
					gameDonCheck(index);
					return true;
				case 'sheriff':
					gameSheriffCheck(index);
					return true;
				case 'night kill speaking':
					if (game.time.round == 1)
					{
						gameSetLegacy(index);
						return true;
					}
					break;
				}
			}
			else switch (game.time.time)
			{
			case 'start':
				if (code == /*g*/71)
				{
					gameGenerateRoles();
					return true;
				}
				break;
			case 'speaking':
				if (code == /*-*/189 || code == /*n*/78)
				{
					gameNominatePlayer(-1);
					return true;
				}
				break;
			case 'voting':
				if (code == /*+*/187 || code == /*a*/65)
				{
					gameVoteAll(1);
					return true;
				}
				else if (code == /*-*/189 || code == /*n*/78)
				{
					gameVoteAll(0);
					return true;
				}
				break;
			case 'voting kill all':
				if (code == /*+*/187 || code == /*a*/65)
				{
					gameAllVoteToKillAll(true);
					return true;
				}
				else if (code == /*-*/189 || code == /*n*/78)
				{
					gameAllVoteToKillAll(false);
					return true;
				}
				break;
			case 'shooting':
				if (code == /*-*/189 || code == /*n*/78)
				{
					let shots = gameGetShots();
					for (let i = 0; i < shots.length; ++i)
					{
						gameShoot(-1, shots[i][0]);
					}
					return true;
				}
				break;
			case 'don':
				if (code == /*-*/189 || code == /*n*/78)
				{
					gameDonCheck(-1);
					return true;
				}
				break;
			case 'sheriff':
				if (code == /*-*/189 || code == /*n*/78)
				{
					gameSheriffCheck(-1);
					return true;
				}
				break;
			case 'night kill speaking':
				if ((code == /*-*/189 || code == /*n*/78) && game.time.round == 1)
				{
					gameSetLegacy(-1);
					return true;
				}
				break;
			}
		}
		else
		{			
			if (code == /*s*/83 && (_settingsFlags & 16/*GAME_SETTINGS_RANDOMIZE_SEATING*/) != 0)
			{
				gameRandomizeSeats();
				return true;
			}
			
			if (index >= 0)
			{
				uiRegisterPlayer(index);
				return true;
			}
		}
	}
	return false;
}

function _uiOnKey(e)
{
	if (_uiProceedKeyEvent(e))
	{
		e.preventDefault();
	}
}

//-----------------------------------------------------------
// Timer
//-----------------------------------------------------------
// The two sounds of the timer - 'prompt-snd' and 'end-snd', the audio elements uiStart() makes.
//
// A sound always starts from its beginning. pause() leaves an audio where it was, and play()
// goes on from there - so a sound that was cut by the next move used to come back as its own
// tail the next time: the silence at the end of the end sound, or the bell long faded away. That
// is why the sounds were heard at one time and not at another.
var _sndUnlocking = {}; // the sounds that are being played silently by _sndUnlock() right now
var _sndUnlocked = {}; // the sounds that have been played from a gesture of the user

// A volume kept on this device: a share of the full one, over 0 and up to 1; 1 if none is kept.
function _uiKeptVolume(key)
{
	let v = NaN;
	try
	{
		v = parseFloat(localStorage[key]);
	}
	catch (e)
	{
	}
	return v > 0 && v <= 1 ? v : 1;
}

// The volume of everything the game plays - the music, the voice, the sounds of the timer - the slider beside the
// songs (_musicShow() in game-music.js). Each of them is heard at the volume the settings of the game give it, times
// this one: turning it down turns them all down together, keeping how loud each is against the others.
function uiVolume()
{
	return _uiKeptVolume('game-volume');
}

function uiSetVolume(v)
{
	if (!(v > 0 && v <= 1))
	{
		return;
	}
	try
	{
		localStorage['game-volume'] = String(v);
	}
	catch (e)
	{
	}
	musicLevelChanged(0.1); // the music playing follows at once; the voice, from its next phrase
}

// How loud the sounds of the timer are in the settings of the game (form/game_settings.php), on this device.
function sndVolume()
{
	return _uiKeptVolume('sound-volume');
}

function sndSetVolume(v)
{
	if (v > 0 && v <= 1)
	{
		try
		{
			localStorage['sound-volume'] = String(v);
		}
		catch (e)
		{
		}
	}
}

// The AudioContext of the game, one for the music and the sounds of the timer. It is made, or woken up, from a touch
// of the page: before one a tablet keeps it silent. null where the browser has no Web Audio.
var _uiAudio = null;
var _uiAudioTried = false;

function uiAudioContext()
{
	if (!_uiAudioTried)
	{
		_uiAudioTried = true;
		try
		{
			let Ctx = window.AudioContext || window.webkitAudioContext;
			if (Ctx)
			{
				_uiAudio = new Ctx();
			}
		}
		catch (e)
		{
			console.log('No Web Audio - ' + e);
			_uiAudio = null;
		}
		// An iPad silences Web Audio with the switch of its sound, where an <audio> went on playing: the game is heard
		// as a player of music is, and not as the sounds of a game that a silent device keeps quiet.
		try
		{
			if (_uiAudio && navigator.audioSession && navigator.audioSession.type == 'auto')
			{
				navigator.audioSession.type = 'playback';
			}
		}
		catch (e)
		{
		}
	}
	if (_uiAudio && _uiAudio.state != 'running')
	{
		let r = _uiAudio.resume();
		if (r && r.catch)
		{
			r.catch(function() {});
		}
	}
	return _uiAudio;
}

// The sounds of the timer through Web Audio, each at its volume times that of the whole game: an iPad does not let the
// volume of an <audio> be changed, and there they were always at the full one. Each is taken whole and decoded once,
// after the first touch of the page (_sndUnlock()). Until it is, or when the AudioContext is not running, the sound is
// played by its <audio> as it always was.
var _sndBuffers = {}; // id -> the AudioBuffer of the sound; true while it is being taken, 'failed' if it can not be decoded
var _sndSources = {}; // id -> the AudioBufferSourceNode playing it

function _sndLoad(id)
{
	let ctx = _uiAudio;
	let snd = document.getElementById(id);
	if (!ctx || !snd || !snd.src || _sndBuffers[id] || typeof fetch != 'function')
	{
		return;
	}
	_sndBuffers[id] = true;
	fetch(snd.src, { credentials: 'same-origin' }).then(function(r)
	{
		if (!r.ok)
		{
			throw new Error('HTTP ' + r.status);
		}
		return r.arrayBuffer();
	}).then(function(data)
	{
		// the form with the two functions: an older Safari returns no Promise
		ctx.decodeAudioData(data, function(buffer)
		{
			_sndBuffers[id] = buffer;
		}, function(e)
		{
			console.log('Sound ' + id + ' could not be decoded - ' + e);
			_sndBuffers[id] = 'failed'; // not taken again: its <audio> plays it
		});
	}).catch(function(e)
	{
		console.log('Sound ' + id + ' - ' + e);
		delete _sndBuffers[id]; // taken again at the next touch
	});
}

// Plays a decoded sound at the volume v. Returns its source, or null if it can not be played so now.
function _sndPlayBuffer(buffer, v)
{
	let ctx = _uiAudio;
	if (!ctx || !buffer || typeof buffer != 'object')
	{
		return null;
	}
	if (ctx.state != 'running')
	{
		uiAudioContext(); // woken up for the next time; this time it is the <audio>
		return null;
	}
	let source = ctx.createBufferSource();
	source.buffer = buffer;
	let gain = ctx.createGain();
	gain.gain.value = v;
	source.connect(gain);
	gain.connect(ctx.destination);
	source.start(0);
	return source;
}

// The button of a sound in the settings of the game (form/game_settings.php): plays it the way the timer will, at the
// volume v. False where there is no Web Audio, and the settings play it themselves.
var _sndTrySource = null;

function sndTry(url, v)
{
	let ctx = uiAudioContext(); // the press is a touch: it wakes the AudioContext up
	if (!ctx || typeof fetch != 'function')
	{
		return false;
	}
	let audio = function()
	{
		let a = new Audio(url);
		a.volume = v;
		let r = a.play();
		if (r && r.catch)
		{
			r.catch(function() {});
		}
	};
	fetch(url, { credentials: 'same-origin' }).then(function(r)
	{
		if (!r.ok)
		{
			throw new Error('HTTP ' + r.status);
		}
		return r.arrayBuffer();
	}).then(function(data)
	{
		ctx.decodeAudioData(data, function(buffer)
		{
			if (_sndTrySource)
			{
				try
				{
					_sndTrySource.stop(0);
				}
				catch (e)
				{
				}
			}
			_sndTrySource = _sndPlayBuffer(buffer, v);
			if (!_sndTrySource)
			{
				audio();
			}
		}, audio);
	}).catch(function(e)
	{
		console.log('Sound ' + url + ' - ' + e);
	});
	return true;
}

function _sndStop(id)
{
	let source = _sndSources[id];
	if (source)
	{
		delete _sndSources[id];
		try
		{
			source.stop(0);
		}
		catch (e)
		{
		}
	}
	let snd = document.getElementById(id);
	if (snd)
	{
		snd.pause();
		snd.currentTime = 0;
	}
}

function _sndPlay(id, secondTry)
{
	let snd = document.getElementById(id);
	if (!snd)
	{
		return;
	}

	let v = sndVolume() * uiVolume();
	if (!secondTry)
	{
		_sndStop(id);
		let source = _sndPlayBuffer(_sndBuffers[id], v);
		if (source)
		{
			_sndSources[id] = source;
			source.onended = function()
			{
				if (_sndSources[id] === source)
				{
					delete _sndSources[id];
				}
			};
			return;
		}
	}

	// If _sndUnlock() is playing it silently, this takes the sound over.
	_sndUnlocking[id] = false;
	snd.muted = false;
	snd.volume = v; // an iPad does not let it be changed: there it is always the full one
	snd.currentTime = 0;
	let p = snd.play();
	if (p && p.catch)
	{
		p.catch(function(error)
		{
			console.error('Sound ' + id + ' failed:', error);
			// AbortError is the sound stopped before it started - the next move came. NotAllowedError
			// is the browser wanting a gesture of the user first - see _sndUnlock(). Anything else is
			// the sound that is not there: it was not loaded when the game was opened, or what was
			// loaded is gone. It is loaded again, once, and not left dead until the page is reloaded.
			if (!secondTry && error && error.name != 'AbortError' && error.name != 'NotAllowedError')
			{
				snd.load();
				_sndPlay(id, true);
			}
		});
	}
}

// Safari plays a sound that nobody has asked for by touching the screen only if the same audio has
// once been played from a touch. The timer is not a touch, so on an iPad the sounds never came.
// Here every sound is played silently from the first thing the user does on the page, and after
// that the timer can play it.
function _sndUnlock()
{
	let left = 0;
	// Web Audio: the AudioContext is woken up by the touch - an older Safari wants something played in it too, a
	// moment of silence - and the sounds are taken for it. Asked again at every touch until both are there.
	let ctx = uiAudioContext();
	if (ctx)
	{
		try
		{
			let silence = ctx.createBufferSource();
			silence.buffer = ctx.createBuffer(1, 1, 22050);
			silence.connect(ctx.destination);
			silence.start(0);
		}
		catch (e)
		{
		}
		['prompt-snd', 'end-snd'].forEach(function(id)
		{
			_sndLoad(id);
			if (typeof _sndBuffers[id] != 'object' && _sndBuffers[id] !== 'failed')
			{
				++left;
			}
		});
	}

	['prompt-snd', 'end-snd'].forEach(function(id)
	{
		if (_sndUnlocked[id])
		{
			return;
		}

		++left;
		let snd = document.getElementById(id);
		// A sound that is playing is left alone, and so is a sound that could not be loaded - it
		// is _sndPlay() that loads it again, and the next gesture after that unlocks it.
		if (!snd || _sndUnlocking[id] || !snd.paused || snd.error)
		{
			return;
		}

		let done = function(unlocked)
		{
			if (_sndUnlocking[id]) // otherwise _sndPlay() has it, and it must be heard
			{
				_sndUnlocking[id] = false;
				snd.pause();
				snd.currentTime = 0;
				snd.muted = false;
			}
			if (unlocked)
			{
				_sndUnlocked[id] = true;
			}
		};

		_sndUnlocking[id] = true;
		snd.muted = true;
		let p = snd.play();
		if (p && p.then)
		{
			p.then(function() { done(true); }).catch(function() { done(false); });
		}
		else
		{
			done(true);
		}
	});

	if (left <= 0)
	{
		document.removeEventListener('touchend', _sndUnlock, true);
		document.removeEventListener('click', _sndUnlock, true);
		document.removeEventListener('keydown', _sndUnlock, true);
	}
}

function _sndWaitForGesture()
{
	document.addEventListener('touchend', _sndUnlock, true);
	document.addEventListener('click', _sndUnlock, true);
	document.addEventListener('keydown', _sndUnlock, true);
}

var timer = new function()
{
	var _start = 0;
	var _max = 0;
	var _cur = 0;
	var _prompt = 0;
	var _blinkCount = 0;
	var _html = '<table id="t-area" class="timer timer-0" width="100%"><tr><td width="1"><button id="timerBtn" class="timer" onclick="timer.toggle()"><img id="timerImg" src="images/resume_big.png" class="timer"></button></td><td><div id="timer" class="timer"></div></td><td width="1"><button class="timer" onclick="timer.inc(-10)"><img src="images/dec_big.png" class="timer"></button></td><td width="1"><button class="timer" onclick="timer.inc(10)"><img src="images/inc_big.png" class="timer"></button></td></tr></table>';
	var _hidden = true;
	var _waiting = false; // started, but waiting for the voice to say what the game came to - see start()
	var _waitToken = 0;
	
	function _blink()
	{
		if (_blinkCount <= 0) return;
		try
		{
			let a = $('#t-area');
			let c = a.attr('class');
			let i = c.indexOf('timer-') + 6;
			let n = (i >= 0 ? parseInt(c.substr(i, 1)) + 1 : 1);
			if (isNaN(n) || n > 1)
			{
				n = 0;
				--_blinkCount;
			}
			a.attr('class', 'timer timer-' + n);
			setTimeout(_blink, 60);
		}
		catch (err)
		{
		}
	}
	
	function _set(val)
	{
		if (val < 0) val = 0;
		let m = Math.floor(val / 60);
		let s = val % 60;
		if (s < 10)
		{
			s = '0' + s;
		}
		try
		{
			$('#timer').html(m + ':' + s);
		}
		catch (err)
		{
		}
	}
	
	function _get()
	{
		let v = 0;
		try
		{
			let a = $('#timer').html().split(':');
			if (a.length > 0)
			{
				let m = 0;
				if (a.length == 1)
				{
					v = parseInt(a[0]);
				}
				else
				{
					m = parseInt(a[0]);
					if (isNaN(m)) m = 0;
					v = parseInt(a[1]);
				}
				if (isNaN(v)) v = 0;
				v += m * 60;
			}
		}
		catch (err)
		{
		}
		return v;
	}
	
	this.hide = function(clockHtml)
	{
		if (!clockHtml)
			clockHtml = '';
		$('#clock').html(clockHtml);
		_hidden = true;
		_start = 0;
	}
	
	this.reset = function(total)
	{
		timer.unwait();
		_sndStop('prompt-snd');
		_sndStop('end-snd');
		if (_start > 0)
		{
			$('#timerImg').attr('src', "images/resume_big.png");
			_start = 0;
		}
		_cur = _max = total;
		_prompt = total / 6;
		_set(_cur);
		$('#t-area').attr('class', total > 0 ? 'timer timer-0' : 'timer timer-1');
	}
	
	this.show = function()
	{
		if (_hidden)
		{
			$('#clock').html(_html);
			_hidden = false;
		}
		
		$('#t-area').attr('class', 'timer timer-0');
		
		_blinkCount = 0;
		_max = _cur;
		if (_start > 0)
		{
			$('#timerImg').attr('src', "images/pause_big.png");
			_start = (new Date()).getTime();
		}
		_set(_cur);
	}
	
	// The timer was started while the voice speaks, and waits for it: it is not any more, the voice was stopped.
	this.unwait = function()
	{
		if (_waiting)
		{
			_waiting = false;
			if (_start <= 0)
			{
				$('#timerImg').attr('src', "images/resume_big.png");
			}
		}
	}

	this.stop = function(continueSound)
	{
		timer.unwait();
		if (_start > 0)
		{
			try
			{
				$('#timerImg').attr('src', "images/resume_big.png");
			}
			catch (err)
			{
			}
			_start = 0;
		}
		if (!continueSound)
		{
			_sndStop('prompt-snd');
			_sndStop('end-snd');
		}
	}
	
	this.start = function()
	{
		if (_start <= 0)
		{
			// The voice says what the game came to - see js/src/game-voice.js - and the timer starts when it
			// is said: the speech is not eaten by the phrase that gives the floor. Even with nothing on the
			// timer, so that a missed speech is said this way too. The button is Pause from the moment the
			// voice speaks: pressed, it stops the voice - see toggle().
			if (_waiting)
			{
				return;
			}
			let token = ++_waitToken;
			if (voiceOnTimerStart(function()
				{
					if (_waiting && token == _waitToken)
					{
						_waiting = false;
						timer.start();
					}
				}))
			{
				_waiting = true;
				$('#timerImg').attr('src', "images/pause_big.png");
				return;
			}
			_cur = _max = _get();
			try
			{
				// Pause if it goes - and back to Resume when there is nothing on it, after the voice said a missed speech
				$('#timerImg').attr('src', _max > 0 ? "images/pause_big.png" : "images/resume_big.png");
			}
			catch (err)
			{
			}
			if (_max > 0)
			{
				_start = (new Date()).getTime();
			}
		}
	}

	// The button of the timer. As Pause it stops the voice too - whatever it says.
	this.toggle = function()
	{
		if (_start > 0 || _waiting)
		{
			timer.unwait();
			voiceStop();
			timer.stop();
		}
		else
		{
			timer.start();
		}
	}

	this.inc = function(s)
	{
		let t;
		if (_start > 0)
		{
			if (isNaN(_max)) _max = 0;
			_max += s;
			if (_max < 0) _max = 0;
			_cur = t = _max - Math.round(((new Date()).getTime() - _start) / 1000);
		}
		else
		{
			t = _get() + s;
		}
		_set(t);
		$('#t-area').attr('class', 'timer timer-0');
	}

	this.tick = function()
	{
		if (_start > 0)
		{
			let t = _max - Math.round(((new Date()).getTime() - _start) / 1000);
			if (t <= 0)
			{
				_sndStop('prompt-snd');
				_sndPlay('end-snd');
				if ((_settingsFlags & 8/*GAME_SETTINGS_NO_BLINKING*/) == 0)
				{
					_blinkCount = 12;
					_blink();
				}
				_cur = 0;
				_set(_cur);
				timer.stop(true);
			}
			else
			{
				if (_get() > _prompt && t <= _prompt)
				{
					_sndPlay('prompt-snd');
					if ((_settingsFlags & 8/*GAME_SETTINGS_NO_BLINKING*/) == 0)
					{
						_blinkCount = 2;
						_blink();
					}
				}
				_cur = t;
				_set(t);
			}
		}
	}
} // timer

setInterval(timer.tick, 1000);

//-----------------------------------------------------------
// Public API
//-----------------------------------------------------------
function uiStart(eventId, tableNum, roundNum)
{
	_openedEventId = eventId;
	_openedTableNum = tableNum;
	_openedGameNum = roundNum;
	$(window).on('resize', _uiFitWidth);
	$('#ops').click(function()
	{
		let menu = $('#ops-menu').menu();
		menu.show(0, function()
		{
			menu.position(
			{
				my: "left top",
				at: "left bottom",
				of: $('#ops')
			});
			$(document).one("click", function() { menu.hide(); });
		});
		return false;
	});
	
	timer.show();
	
	// Todo: when the old client will be removed, make demo unhidden in css and remove this code
	if (eventId <= 0)
	{
		$('#demo').show();
	}
	
	document.addEventListener("keydown", _uiOnKey); 
	
	gameInit(eventId, tableNum, roundNum, _uiRender, _uiErrorListener, _uiConnectionListener, function(data)
	{
		$('#version').html(game.version);
		$('#sound').html('<audio id="prompt-snd" preload="auto"></audio><audio id="end-snd" preload="auto"></audio>');
		document.getElementById('prompt-snd').src = data.prompt_sound;
		document.getElementById('prompt-snd').load();
		document.getElementById('end-snd').src = data.end_sound;
		document.getElementById('end-snd').load();
		_sndWaitForGesture();
		_settingsFlags = data.flags;
		musicInit(data.music);
	});
}
	
//-----------------------------------------------------------
// Pause
//-----------------------------------------------------------
// Whether the Pause button is there, and whether it can be pressed. A pause is for the stream -
// it brings up the scene set against it and covers the picture (see gamePause() in game.js) -
// so it is only a game switching its own scenes that can be paused. The button stays in its
// place greyed out rather than going away, so that the row of buttons does not jump every time
// the switching is turned on or off. game.php says both, as it learns them - see
// sceneButtonsRead() there. A game that is already paused can always be resumed.
var _pauseOffered = false, _pauseAllowed = false;

function uiAllowPause(offered, allowed)
{
	offered = !!offered;
	allowed = !!allowed;
	if (offered != _pauseOffered || allowed != _pauseAllowed)
	{
		_pauseOffered = offered;
		_pauseAllowed = allowed;
		_uiShowPause();
	}
}

// The button, and the word over the table while the game is paused - drawn the way the demo is.
function _uiShowPause()
{
	let paused = gameIsPaused();
	let html = '';
	if (paused || _pauseOffered)
	{
		// The word does not change with the state, because the state is said by the mark the
		// button carries - it is a box ticked or not, like Auto beside it (see game_look.css).
		html = '<button class="scene-btn pause-btn' + (paused ? ' current' : '') + '"' +
			((paused || _pauseAllowed) ? '' : ' disabled') + ' onclick="uiPause()">' +
			l('Pause') + '</button>';
	}
	$('#pause-box').html(html);

	let reason = paused ? game.pause.reason : '';
	$('#paused').html(paused ? l('Paused') + (reason ? '<div class="paused-reason">' + l('Pause_' + reason) + '</div>' : '') : '').toggle(paused);
}

// Pausing asks why, and the answer is what the stream says over the picture; a pause with no
// reason given says only that the game is paused. Resuming asks nothing.
function uiPause()
{
	if (!isSet(game) || game == null)
	{
		return; // the game has not come from the site yet
	}
	if (gameIsPaused())
	{
		gameResume();
		return;
	}

	let buttons = {};
	let pause = function(reason)
	{
		return function()
		{
			$(this).dialog('close');
			timer.stop();
			voiceStop(); // see js/src/game-voice.js
			gamePause(reason);
		};
	};
	buttons[l('Pause_video')] = pause('video');
	buttons[l('Pause_tech')] = pause('tech');
	buttons[l('PauseNoReason')] = pause('');
	buttons[l('Cancel')] = function() { $(this).dialog('close'); };
	// Four buttons do not fit in one row of it, and the one that goes down to the next row is
	// Cancel - which is kept to the right there, where it is in every other dialog. See .pause-dlg
	// in game.css.
	dlg.custom('<p>' + l('PauseWhy') + '</p>', l('Pause'), 560, buttons, undefined, 'confirm').
		closest('.ui-dialog').addClass('pause-dlg');
}

// A vote of the player at voter (0-9), by a click on it or by its key. Whether the first vote of
// day 0 marks the four players after the voter too is the referee's setting.
function uiVote(voter)
{
	gameVote(voter, (_settingsFlags & 32/*GAME_SETTINGS_SINGLE_VOTE_DAY0*/) == 0);
}

// Call this to change a player at num. Don't use gameSetPlayer.
// User with userId must be registered for the event. Use uiRegisterPlayer instead if uncertain.
function uiSetPlayer(num, userId)
{
	if (userId)
	{
		$('#player' + num).val(userId);
	}
	else
	{
		userId = $('#player' + num).val();
	}
	
	let n = gameSetPlayer(num, userId);
	if (n >= 0)
	{
		$('#player' + n).val(0);
	}
}

function uiRegisterPlayer(num, data)
{
	if (data)
	{
		regs = data.regs;
		uiSetPlayer(num, data.user_id);
	}
	else
	{
		// The test game registers nobody: whoever is found is put at the table and nowhere else.
		dlg.infoForm("form/event_register_player.php?num=" + num + "&event_id=" + game.eventId + (game.test ? "&test=1" : ""), 800);
	}
}

function uiCreatePlayer(num)
{
	dlg.form("form/event_create_player.php?event_id=" + game.eventId, function(data) { uiRegisterPlayer(num, data); }, 500);
}

function uiConfig(txt, onClose)
{
	function _genHtml()
	{
		let html = '<table class="dialog_form" width="100%">';
		let moderatorId = isSet(game.moderator) && isSet(game.moderator.id) ? game.moderator.id : 0;
		
		if (txt)
		{
			html += '<tr><td colspan="2" align="center"><p><b>' + txt + '</b></p></td></tr>';
		}
		
		html += '<tr><td><label for="referee">' + l('Moder') + ':</label></td><td><table class="transp" width="100%"><tr><td width="30"><button class="icon" onclick="uiRegisterPlayer(10)">' + _uiIcon('user') + '</button></td><td><select id="referee">'
		html += _uiOption(0, moderatorId, '');
		for (let i in regs)
		{
			let r = regs[i];
			html += _uiOption(r.id, moderatorId, r.name);
		}
		html += '</select></td></tr></table></td></tr>';
		if (langs.length > 1)
		{
			html += '<tr><td><label for="dlg-lang">' + l('Lang') + ':</label></td><td><select id="dlg-lang">';
			for (let i in langs)
			{
				let lang = langs[i];
				html += _uiOption(lang.code, game.language, lang.name);
			}
			html += '</select></td></tr>';
		}
		
		// Out of competition: the game does not count in its event and tournament. Whether it goes into
		// the ratings is not set here - the site works it out from who played it.
		// One checkbox to a line, its words wrapping under themselves rather than under the box - see
		// label.check-line in site.css.
		html += '<tr><td colspan="2"><label class="check-line"><input type="checkbox" id="dlg-out"';
		if (!gameIsCounted())
		{
			html += ' checked';
		}
		html += '><span>' + l('OutOfCompetition') + '</span></label>';

		html += '</td></tr>';

		html += '<tr><td colspan="2"><p>' + l('Accurate') + '</p>';
		for (const letter of _cofigurableFeatures)
		{
			html += '<label class="check-line"><input type="checkbox" id="dlg-f-' + letter + '"' + (gameHasFeature(letter) ? ' checked' : '') + '><span>' + l('feature_' + letter) + '</span></label>';
		}
		html += '</td></tr>';

		html += '</table>';
		return html;
	}
	
	function _refresh()
	{
		$('#content').html(_genHtml());
	}
	
	let html = '<div id="content">' + _genHtml() + '</div>';
	_renderCallback = _refresh;
	dlg.okCancel(html, $('#game-id').text(), 500, function()
	{
		_renderCallback = null;
		gameSetIsCounted($('#dlg-out').attr('checked') ? 0 : 1);
		if (langs.length > 1)
		{
			gameSetLang($('#dlg-lang').val());
		}
		gameSetPlayer(10, $('#referee').val());
		let entered = '';
		for (const letter of _cofigurableFeatures)
		{
			let on = $('#dlg-f-' + letter).attr('checked');
			gameSetFeature(letter, on);
			if (on)
			{
				entered += letter;
			}
		}

		// Kept against the account, so that the referee's next game starts the way they left this
		// one. Said here, where they say it, and nowhere else: what a game turns out to hold is not
		// an answer to this question - see the features op of api/ops/game.php. A game played on
		// its own, outside any event, has nobody to remember it for.
		if (isSet(game.eventId) && game.eventId > 0)
		{
			json.post('api/ops/game.php', { op: 'features', features: entered });
		}
		if (!isSet(game.moderator) || !isSet(game.moderator.id) || game.moderator.id == 0)
		{
			dlg.error(l('EnterModer'), undefined, undefined, function() { uiConfig(txt, onClose); });
		}
		else if (onClose)
		{
			onClose();
		}
	});
}

function uiSetRole(num, role)
{
	if (!role)
	{
		role = $('#role-' + num).val();
	}
	gameSetRole(num, role);
}

function _uiSwapRoles(num)
{
	let dlgId = dlg.curId();
	if (!gameExchangeRoles(num, $('#dlg-role').val()))
	{
		dlg.error(l('SwapRolesFail'));
	}
	dlg.close(dlgId);
}

// One line of that menu: the icon, then what it does, and red where it cannot be undone - the
// player is out of the game with penalty points, or their team has lost it.
function _uiAction(num, action, icon, text, danger)
{
	return '<button class="leave' + (danger ? ' danger' : '') + '" onclick="_uiPlayerAction(' + num + ', ' + action + ')">' +
		_uiIcon(icon) + '<span>' + text + '</span></button>';
}

// What a referee can do to a player, as the menu of the "..." at the end of their row.
function uiPlayerActions(num)
{
	let player = game.players[num];
	let html = '<center>';
	if (isSet(game.time) && ((game.time.time == 'speaking' && gameCompareTimes({ time: 'speaking', speaker: num + 1, round: game.time.round }, game.time) <= 0) || game.time.time == 'voting start'))
	{
		let nom = -1;
		if (isSet(player.nominating) && game.time.round < player.nominating.length && player.nominating[game.time.round] != null)
		{
			nom = player.nominating[game.time.round] - 1;
		}
		html += '<p class="dlg-pick"><label for="dlg-nominate">' + l("DidNom") + ':</label> <select id="dlg-nominate" onchange="_uiChangeNomination(' + num + ')">' + _uiOption(-1, nom, '');
		for (let i = 0; i < 10; ++i)
		{
			if (!isSet(game.players[i].death))
			{
				html += _uiOption(i, nom, i + 1);
			}
		}
		html += '</select></p><br>';
	}
	html += '<div class="act-menu">' +
		_uiAction(num, 'gamePlayerGiveUp', 'give-up', l('GiveUp'), false) +
		_uiAction(num, 'gamePlayerKickOut', 'kick-out', l('KickOut'), true) +
		_uiAction(num, 'gamePlayerTeamKickOut', 'team-kick-out', l('TeamKickOut'), true);
	if (isSet(player.warnings) && player.warnings.length > 0)
	{
		html += _uiAction(num, 'gamePlayerRemoveWarning', 'warn-minus', l('RemoveWarning'), false);
	}
	if (isSet(player.techFouls) && player.techFouls.length > 0)
	{
		html += _uiAction(num, 'gamePlayerRemoveTechFoul', 'tech-foul-minus', l('RemoveTechFoul'), false);
	}
	html += '</div>';
	
	if (isSet(game.time) && game.time.time != 'end')
	{
		html += '<br><p class="dlg-pick"><label for="dlg-role">' + l('SwapRole') + ':</label> <select id="dlg-role" onchange="_uiSwapRoles(' + num + ')"><option value="-1"></option>';
		for (let i = 0; i < 10; ++i)
		{
			if (i != num)
			{
				let p = game.players[i];
				if (isSet(p.role))
				{
					if (!isSet(player.role) || p.role != player.role)
						html += '<option value="' + i + '">' + (i + 1) + '</option>';
				}
				else if (isSet(player.role) && player.role != 'civ')
					html += '<option value="' + i + '">' + (i + 1) + '</option>';
			}
		}
		html += '</select></p>';
	}
	
	html += '</center>';
	
	dlg.custom(html, l('PlayerActions', num + 1), 460, {});
}

function uiCancelGame(backPage)
{
	dlg.yesNo(l('CancelGame'), null, null, function() { gameCancel(backPage); });
}

function uiArrangePlayer(num, night)
{
	if (!isSet(night))
	{
		night = parseInt($('#arr-' + num).val());
	}
	gameArrangePlayer(num, night);
}

function _uiBestClicked(type)
{
	switch (type)
	{
		case 0:
			$('#dlg-bp').attr("checked", !$('#dlg-bp').attr("checked"));
			$('#dlg-bm').attr("checked", false);
			$('#dlg-wm').attr("checked", false);
			break;
		case 1:
			$('#dlg-bp').attr("checked", false);
			$('#dlg-bm').attr("checked", !$('#dlg-bm').attr("checked"));
			$('#dlg-wm').attr("checked", false);
			break;
		case 2:
			$('#dlg-bp').attr("checked", false);
			$('#dlg-bm').attr("checked", false);
			$('#dlg-wm').attr("checked", !$('#dlg-wm').attr("checked"));
			break;
	}
}

function uiBonusPoints(num, bonusObj)
{
	let p = game.players[num];
	
	if (!bonusObj)
	{
		bonusObj = { points: 0, title: null, comment: '' };
		if (isSet(p.comment))
		{
			bonusObj.comment = p.comment;
		}
		if (isSet(p.bonus))
		{
			if (isArray(p.bonus))
			{
				for (let i = 0; i < p.bonus.length; ++i)
				{
					if (isNumber(p.bonus[i]))
					{
						bonusObj.points = parseFloat(p.bonus[i]);
					}
					else
					{
						bonusObj.title = p.bonus[i];
					}
				}
			}
			else if (isNumber(p.bonus))
			{
				bonusObj.points = parseFloat(p.bonus);
			}
			else
			{
				bonusObj.title = p.bonus;
			}
		}
	}
	
	let html = '<table class="dialog_form" width="100%">';
	
	html += '<tr><td><label for="dlg-points">' + l('ExtraPoints') + ':</label></td><td><table width="100%" class="transp"><tr><td><input type="number" style="width: 45px;" step="0.1" id="dlg-points"';
	if (bonusObj.points)
	{
		html += ' value="' + bonusObj.points + '"';
	}
	html += '></td><td align="right"><button id="dlg-bp" class="best" onclick="_uiBestClicked(0)"';
	if (bonusObj.title == 'bestPlayer') html += ' checked';
	html += '><img src="images/best_player.png" width="24" title="' + l('BestPlayer') + '"></button><button id="dlg-bm" class="best" onclick="_uiBestClicked(1)"';
	if (bonusObj.title == 'bestMove') html += ' checked';
	html += '><img src="images/best_move.png" width="24" title="' + l('BestMove') + '"></button><button id="dlg-wm" class="best" onclick="_uiBestClicked(2)"';
	if (bonusObj.title == 'worstMove') html += ' checked';
	html += '><img src="images/worst_move.png" width="24" title="' + l('WorstMove') + '"></button></td></tr></table></td></tr>';
	html += '<tr><td valign="top"><label for="dlg-comment">' + l('Comment') + ':</label></td><td><textarea id="dlg-comment" placeholder="' + l('CommentPh') + '" cols="50" rows="8">';
	if (bonusObj.comment)
	{
		html += bonusObj.comment;
	}
	html += '</textarea></td></tr>';
	html += '</table>';
	
	dlg.okCancel(html, l('ExtraPointsFor', p.name), 620, function()
	{
		bonusObj.points = parseFloat($("#dlg-points").val());
		bonusObj.comment = $('#dlg-comment').val();
		bonusObj.title = null;
		if ($("#dlg-bp").attr("checked"))
			bonusObj.title = "bestPlayer";
		else if ($("#dlg-bm").attr("checked"))
			bonusObj.title = "bestMove";
		else if ($("#dlg-wm").attr("checked"))
			bonusObj.title = "worstMove";
		if (!gameSetBonus(num, bonusObj.points, bonusObj.title, bonusObj.comment))
		{
			uiBonusPoints(num, bonusObj);
		}
	});
}

function uiBugReport()
{
	let html = '<table class="dialog_form" width="100%"><tr><td align="center"><textarea id="dlg-comment" placeholder="' + l('BugReportPh') + '" cols="60" rows="8"></textarea></td></tr></table>';
	dlg.okCancel(html, l('BugReport'), 500, function()
	{
		let txt = $('#dlg-comment').val().trim();
		if (txt.length == 0)
		{
			uiBugReport();
		}
		else
		{
			gameBugReport(txt, function()
			{
				dlg.info(l('BugReported'));
			});
		}
	});
}

function uiSettings()
{
	let url = "form/game_settings.php";
	if (game.clubId)
		url += "?club_id=" + game.clubId;
	dlg.form(url, refr, 600);
}

function uiViewGame()
{
	goTo('view_game.php', {bck: 1, event_id: game.eventId, table_num: game.tableNum, game_num: game.gameNum});
}

function uiSetRules()
{
	// make sure game exists
	gameDirty(true);
	gameSave(function()
	{
		dlg.form("form/rules_edit.php?event_id=" + game.eventId + "&table=" + game.tableNum + "&game=" + game.gameNum, refr);
	});
}

function uiNext()
{
	if (isSet(game.time)) 
	{
		if (game.time.time == 'end')
		{
			uiConfig(l('Confirm'), function()
			{
				let hasNoReg = false;
				let allNoReg = true;
				for (let i = 0; i < 10; ++i)
				{
					if (game.players[i].id <= 0)
					{
						hasNoReg = true;
					}
					else
					{
						allNoReg = false;
					}
				}
				
				if (allNoReg)
				{
					dlg.yesNo(l('AllNoReg'), null, null, gameNext);
				}
				else if (hasNoReg)
				{
					dlg.yesNo(l('HasNoReg'), null, null, gameNext);
				}
				else
				{
					gameNext();
				}
			});
		}
		else
		{
			gameNext();
			_uiAskTieByNexts();
		}
	}
	else
	{
		uiConfig(undefined, gameNext);
	}
}

// A tie that came of nothing but Next presses since before the last day is what a game a team gave up looks like
// when the moderator only clicks it to the end - see gameTieByNexts() - so the moderator is asked which it was.
// Closing the dialog leaves the tie.
function _uiAskTieByNexts()
{
	if (gameTieByNexts() == null)
	{
		return;
	}
	let buttons = {};
	buttons[l('TieTown')] = function() { $(this).dialog('close'); gameTeamGivesUp(false); };
	buttons[l('TieMafia')] = function() { $(this).dialog('close'); gameTeamGivesUp(true); };
	buttons[l('TieReal')] = function() { $(this).dialog('close'); };
	dlg.custom('<p>' + l('TieByNexts') + '</p>', l('Tie'), 560, buttons, undefined, 'confirm');
}

var uiBack = gameBack;
