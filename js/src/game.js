var version = "1.3"; // It must exactly match the value of GAME_CURRENT_VERSION in include/game.php
var game; // All vars here can be used by UI code, but it is strongly recommended to use them for reading only. If changes are absolutely needed, make sure gameDirty(...) is called after that.
var log; // array of games in the previous times - it is used to return back in time.
var lastSaved; // index in the log array of the last record that is saved to the server.
var regs; // array of players registered for the event
var langs; // array of languages allowed in the event
var _isDirty = false; // signals if the game needs to be saved
var _runSaving = true; // signals if it's a good time to save current game
var _connectionState = 0; // 0 when connected, 1 when connecting, 2 when disconnected, 3 when error
var _connectionListener; // this function is called when connection status is changed. Parameter is 0 when connected, 1 when connecting, 2 when disconnected, 3 when error
var _errorListener; // parameter type is: 0 - getting game failed; 1 - saving game failed; 2 - version mismatch: must do hard page reload.
var _lastDirtyTime = null; // game time at which function dirty was called last time.
var _gameOnChange; // this function is called every time game changes. Parameter flags is a bit combination of: 

const DEFAULT_FEATURES = 'agsdutclhvknwrox';

// How long one save may be out before it is given up on and made again. A save is attempted
// every second and the one in flight holds the rest back - see gameSave() - so a request that
// never comes back, which is what a machine waking from sleep or a network changing under it
// leaves behind, would stop the game being written down for the rest of the evening. Half a
// minute is far longer than a save has ever taken and short enough that nothing of a round
// happens inside it. Making the same save again is safe: the whole game goes up every time,
// and the tail of the log goes up with the place it belongs at - see update_game_log() in
// api/ops/game.php.
const SAVE_TIMEOUT = 30000;

var statusWaiter = new function()
{
	function setState(state)
	{
		if (_connectionState != state)
		{
			_connectionState = state;
			if (_connectionListener)
			{
				_connectionListener(state);
			}
			return true;
		}
		return false;
	}

	// returning false cancels the operation
	this.start = function()
	{
		return setState(1);
	}
	
	this.success = function()
	{
		setState(http.connected() ? 0 : 2);
	}
	
	// data is the answer the site sent, which http.post hands to whichever waiter is current.
	// It was being taken as far as here and no further: a refusal that named whoever had taken
	// the game over arrived at the screen as a bare sentence, and the screen, having nothing to
	// read a name out of, could only put the sentence up. A load went through the ordinary
	// waiter, which passes it on, so the two behaved differently for the same refusal.
	this.error = function(message, onError, data)
	{
		setState(http.connected() ? 3 : 2);
		if (onError)
		{
			onError(message, data);
		}
	}
	
	this.info = function(message, title, onClose)
	{
		console.log(message);
		onClose();
	}
	
	this.update = function()
	{
		setState(http.connected() ? 0 : 2);
	}

	// Told when the site starts answering, or stops. Nothing is done with it - success() and
	// error() are called straight after and they settle the state between them - but it has to
	// be here: http.connected() hands the news to the waiter the request was made with, and a
	// waiter without this threw where it was called from. That is inside the handlers in
	// http.post(), above the line that ends the request, so the saving was left at state 1 for
	// good: the disk stayed on the screen, and the guard in gameSave() against two requests at
	// once turned into a guard against any request at all. The game went on being played and
	// nothing more of it was written down. It took the first failed save to do it, which is why
	// it looked like it happened out of nowhere and why the connection was fine afterwards.
	this.connected = function(c) {}
} // statusWaiter

function _gameCutArray(arr)
{
	while (arr.length > 0 && arr[arr.length - 1] == null)
	{
		arr.pop();
	}
	return arr.length;
}

function gameHardReload()
{
	localStorage.clear();
	window.location.reload(true);
}

function gameInit(eventId, tableNum, gameNum, gameOnChange, errorListener, connectionListener, onSuccess)
{
	_connectionListener = connectionListener;
	_errorListener = errorListener;
	_gameOnChange = gameOnChange;
	json.post('api/ops/game.php', { op: 'get_current', lod: 1, event_id: eventId, table_num: tableNum, game_num: gameNum }, function(data)
	{
		game = data.game;
		if (!isSet(game.version))
		{
			game.version = version;
		}
		
		if (eventId <= 0)
		{
			if (isSet(game.eventId) && game.eventId > 0)
			{
				console.log('Changed eventId from ' + game.eventId + ' to 0.');
				game.eventId = 0;
			}
			if (game.version != version)
			{
				console.log('Version mismatch the game version is  ' + game.version + '; software version is ' + version);
			}
		}
		else if (game.version != version)
		{
			if (errorListener)
			{
				errorListener(2, l('ErrVersion', version, game.version), data);
			}
			else
			{
				gameHardReload();
			}
		}
		
		log = data.log;
		lastSaved = log.length;
		regs = data.regs;
		langs = data.langs;
		
		// If the game exists in the local storage, we use it instead of the server one.
		// It can exist only when saving the game failed last time.
		if (typeof localStorage == "object")
		{
			let str = localStorage['game'];
			if (typeof str != "undefined" && str != null)
			{
				let g = jQuery.parseJSON(str);
				if (g.gameNum == gameNum && g.tableNum == tableNum)
				{					
					game = g;
				}
			}
		}
		
		// Save the game every second
		setInterval(gameSave, 1000);
		
		if (onSuccess)
		{
			onSuccess(data);
		}
		_gameOnChange(true);
	}, 
	function (message, data)
	{
		_errorListener(0, message, data);
		// True, and not false: the waiter reads this as "it has been dealt with, say nothing
		// more". False let it put a plain error up over whatever the screen had just decided
		// to show - and over the question offering the game back.
		return true;
	});
}

function gameSave(onSuccess)
{
	// The music of the night goes off before the scene of the day - the one with the microphone - comes up, and it
	// is what is saved here that moves the scenes on. See musicHoldsSave() in game-music.js.
	if (typeof musicHoldsSave == 'function' && musicHoldsSave())
	{
		if (onSuccess)
		{
			setTimeout(function() { gameSave(onSuccess); }, 200); // somebody is waiting for this one
		}
		return;
	}
	if (_isDirty && _runSaving)
	{
		let gameStr = JSON.stringify(game);
		if (_connectionState != 1) // 1 means that the other request is not finished yet
		{
			let w = http.waiter(statusWaiter);
			// console.log('Saving');
			// console.log(lastSaved);
			// console.log(log.slice(lastSaved));
			let params = { op: 'set_current', event_id: game.eventId, table_num: game.tableNum, game_num: game.gameNum, game: JSON.stringify(game), logIndex: lastSaved, log: JSON.stringify(log.slice(lastSaved)) };
			json.post('api/ops/game.php', params, 
			function(data) // success
			{
				// The game is not needed in the local storage any more because the server has it.
				delete localStorage['game'];
				_isDirty = false;
				lastSaved = log.length;
				if (onSuccess)
				{
					onSuccess();
				}
			},
			function(message, data) // error
			{
				// Save it to the local storage if server is not accessible
				if (typeof localStorage == "object")
				{
					localStorage['game'] = gameStr;
				}
				// The answer and not only the message: a refusal can name whoever took the game
				// over, and the screen then offers to take it back - see _uiErrorListener().
				_errorListener(1, message, data);
				// And the screen is the only one to say anything about it. What it says is
				// decided there - once rather than once a second, and as a question where there
				// is something to be done - so the plain error the waiter would otherwise put
				// up on top of it is turned off.
				return true;
			},
			SAVE_TIMEOUT);
			http.waiter(w);
		}
	}
}

function gamePushState()
{
	log.push(structuredClone(game));
}

// Call this after each change in the game. It sets the flag that makes the game to be saved
//
// Any change but Next breaks the run of Next presses the game counts - see game.nextsFrom in gameNext(). A change
// that is not a step of the game played - Back, a pause, the stream, what is entered into the game - passes
// keepNexts and leaves it.
function gameDirty(keepNexts)
{
//	console.log(JSON.stringify(game, undefined, 2));
	if (!keepNexts && isSet(game.nextsFrom))
	{
		delete game.nextsFrom;
	}
	let resetTimer = false;
	_isDirty = true;
	if (game.time == null)
	{
		if (_lastDirtyTime != null)
		{
			_lastDirtyTime = null;
			resetTimer = true;
		}
	}
	else if (_lastDirtyTime == null || gameCompareTimes(_lastDirtyTime, game.time, true) != 0)
	{
		_lastDirtyTime = structuredClone(game.time);
		resetTimer = true;
	}
	_gameOnChange(resetTimer);
}

// Cancels the game and deletes the server record. All game data will be lost
function gameCancel(backPage)
{
	json.post('api/ops/game.php', { op: 'cancel_current', event_id: game.eventId, table_num: game.tableNum, game_num: game.gameNum }, function()
	{
		if (!backPage)
		{
			backPage = {game_num:undefined, demo:undefined};
		}
		goTo(backPage);
	});
}

// For players who were shot this is stooting time.
// For players who were voted out this is voting to them time
// For players who are not dead - end of the game
// If unknown - null
// num - 0 to 9.
// If includingSpeech is true it returns final speech time instead of voting/shooting time.
function _gameGetPlayerDeathTime(num, includingSpeech)
{
	let deathTime = null;
	let player = game.players[num];
	if (!isSet(player.death))
	{
		deathTime = { 'time': 'end' }
		if (isSet(game.time))
			deathTime.round = game.time.round;
	}
	else if (isSet(player.death.time))
	{
		deathTime = structuredClone(player.death.time);
	}
	else if (isSet(player.death.type))
	{
		if (player.death.type == 'day')
		{
			deathTime = { 'round': player.death.round };
			if (includingSpeech)
			{
				deathTime.time = 'day kill speaking';
				deathTime.speaker = num + 1;
			}
			else
			{
				deathTime.votingRound = 0;
				for (let i = 0; i < 10; ++i)
				{
					let p = game.players[i];
					if (isSet(p.voting) && p.voting.length > deathTime.round && isArray(p.voting[deathTime.round]))
					{
						deathTime.votingRound = p.voting[deathTime.round].length - 1;
						break;
					}
				}
				
				if (deathTime.votingRound == 0)
				{
					deathTime.time = 'voting';
					deathTime.nominee = num + 1;
				}
				else
				{
					deathTime.time = 'voting kill all';
				}
			}
		}
		else if (player.death.type == 'night')
		{
			deathTime = { 'round': player.death.round, 'time': (includingSpeech ? 'night kill speaking' : 'shooting') };
		}
		else if (player.death.type == 'warnings')
		{
			deathTime = structuredClone(player.warnings[3]);
		}
		else if (player.death.type == 'techFouls')
		{
			deathTime = structuredClone(player.techFouls[1]);
		}
	}
	return deathTime;
}

// Note: next two functions are not what you expect. They are just a service functions for gameWhoSpeaksFirst(round)
// They return next and prev speakers based on their alive status at the beginning of the round. Not based on their speech. 
// They also do not consider who is speaking first/lase. For example _gamePrevSpeaker(0, 0) returns 9, though 10 does not speak before 1 in round 0. Same: _gameNextSpeaker(9, 0) returns 0, thought 1 does not speak after 10.
function _gameNextSpeaker(index, round)
{
	let dayStart = { "round": round, "time": 'night kill speaking' };
	let end = index;
	do
	{
		if (++index >= 10)
		{
			index = 0;
		}
		
		if (gameCompareTimes(_gameGetPlayerDeathTime(index), dayStart) > 0)
		{
			return index;
		}
	}
	while (index != end);
	return -1;
}

function _gamePrevSpeaker(index, round)
{
	let dayStart = { "round": round, "time": 'night kill speaking' };
	let end = index;
	do
	{
		if (--index < 0)
		{
			index = 9;
		}
		
		if (gameCompareTimes(_gameGetPlayerDeathTime(index), dayStart) > 0)
		{
			return index;
		}
	}
	while (index != end);
	return -1;
}

// returns player index 0-9
function gameWhoSpeaksFirst(round)
{
	if (!isSet(round))
	{
		round = game.time.round;
	}
	
	if (round == 0)
	{
		return _gameNextSpeaker(9, 0);
	}

	let prev = gameWhoSpeaksFirst(round - 1);
	if (gameGetRule(/*RULES_ROTATION*/0) == /*RULES_ROTATION_LAST*/1)
	{
		prev = _gameNextSpeaker(_gamePrevSpeaker(prev, round - 1), round);
	}
	return _gameNextSpeaker(prev, round);
}

// time is a string specifying rough time of the game.
function _gameTimeToInt(time)
{
	switch (time)
	{
	case 'start':
		return 0;
	case 'arrangement':
		return 1;
	case 'relaxed sitting':
		return 2;
	case 'night start':
		return 3;
	case 'shooting':
		return 4;
	case 'don':
		return 5;
	case 'sheriff':
		return 6;
	case 'night end':
		return 7;
	case 'night kill speaking':
		return 8;
	case 'speaking':
		return 9;
	case 'voting start':
		return 10;
	case 'voting':
		return 11;
	case 'voting kill all':
		return 12;
	case 'day kill speaking':
		return 13;
	}
	return 14;
}

// returns: -1 if num1 was nomimaned earlier; 1 if num2; 0 if none of them was nominated, or they are the same player
// num1 and num2 are 1 based. The range is 1-10.
// When votingRound is greater than 0, the function is considering reverce voting with repeated voting (RULES_SPLIT_ORDER) 
function _gameWhoWasNominatedEarlier(round, num1, num2, votingRound)
{
	if (num1 != num2)
	{
		let reverseCoef = (gameGetRule(/*RULES_SPLIT_ORDER*/5) == /*RULES_SPLIT_ORDER_REVERSE*/1 && isSet(votingRound) && (votingRound & 1) != 0 ? -1 : 1);
		let speaksFirst = gameWhoSpeaksFirst(round);
		let i = speaksFirst;
		do
		{
			let p = game.players[i];
			if (isSet(p.nominating) && round < p.nominating.length)
			{
				let n = p.nominating[round];
				if (n == num1)
				{
					return -reverseCoef;
				}
				if (n == num2)
				{
					return reverseCoef;
				}
			}
			
			++i;
			if (i >= 10)
			{
				i = 0;
			}
		} while (i != speaksFirst);
	}
	return 0;
}

// returns <0 if time1 < time2; >0 if time1 > time2; 0 if time1 == time2
// When roughly is true it does not consider order fiels. All times with the same game state are considered the same.
// For example suppose when player 7 speaks in round 2, player 3 gets a warning, then player 4 takes a warning, then player 10 is removed from the game.
// If roughly is false or missing, all four events will appear in order 1. 7 speaks, then 3 gets an order, etc...
// If roughly is true, all four events are considered to happen at the same time - when 7 is speaking.
function gameCompareTimes(time1, time2, roughly)
{
	if (!isSet(time2))
	{
		return isSet(time1) ? 1 : 0;
	}
	if (!isSet(time1))
	{
		return -1;
	}
	
	let round1 = isSet(time1.round) ? time1.round : 0;
	let round2 = isSet(time2.round) ? time2.round : 0;
	if (round1 != round2)
	{
		return round1 - round2;
	}
		
	let t1 = isSet(time1.time) ? time1.time : 'start';
	let t2 = isSet(time2.time) ? time2.time : 'start';
	if (t1 != t2)
	{
		return _gameTimeToInt(t1) - _gameTimeToInt(t2);
	}
		
	let result = 0;
	switch (t1)
	{
	case 'speaking':
		let speaksFirst = gameWhoSpeaksFirst(round1);
		let speaker1 = (time1.speaker < speaksFirst ? 10 + time1.speaker : time1.speaker);
		let speaker2 = (time2.speaker < speaksFirst ? 10 + time2.speaker : time2.speaker);
		result = speaker1 - speaker2;
		break;

	case 'voting':
		if (time1.votingRound != time2.votingRound)
		{
			result = time1.votingRound - time2.votingRound;
		}
		else if (isSet(time1.speaker))
		{
			result = isSet(time2.speaker) ? _gameWhoWasNominatedEarlier(time1.round, time1.speaker, time2.speaker, time1.votingRound) : (isSet(time2.nominee) ? -1 : 1);
		}
		else if (isSet(time1.nominee))
		{
			result = isSet(time2.nominee) ? _gameWhoWasNominatedEarlier(time1.round, time1.nominee, time2.nominee, time1.votingRound) : 1;
		}
		else
		{
			result = isSet(time2.nominee) || isSet(time2.speaker) ? -1 : 0;
		}
		break;
			
	case 'day kill speaking':
		let p = game.players[time1.speaker-1];
		let votingRound = 0;
		if (isSet(p.voting) && round1 < p.voting.length && p.voting[round1].length > 0)
		{
			votingRound = p.voting[round1].length - 1;
		}
		result = _gameWhoWasNominatedEarlier(round1, time1.speaker, time2.speaker, votingRound);
		break;
	}
	
	if (result == 0 && !roughly)
	{
		result = (isSet(time1.order) ? time1.order : -1) - (isSet(time2.order) ? time2.order : -1);
	}
	return result;
}

// Find user registration object for the event.
function gameFindReg(userId)
{
	for (let i in regs)
	{
		if (regs[i].id == userId)
		{
			return regs[i];
		}
	}
	return null;
}

function gameSetPlayer(num, id)
{
	let result = -1;
	if (id != 0)
	{
		if (id == game.moderator.id)
		{
			game.moderator.id = 0;
			if (isSet(game.moderator.name))
			{
				delete game.moderator.name;
			}
			result = 10;
		}
		for (let i = 0; i < 10; ++i)
		{
			let p = game.players[i];
			if (i != num && p.id == id)
			{
				p.id = 0;
				p.name = '';
				result = i;
			}
		}
	}
	
	let r = gameFindReg(id);
	if (num >= 0 && num < 10)
	{
		let p = game.players[num];
		if (r)
		{
			p.id = r.id;
			p.name = r.name;
		}
		else
		{
			p.id = 0;
			p.name = '';
		}
	}
	else if (r)
	{
		game.moderator.id = r.id;
		game.moderator.name = r.name;
	}
	else
	{
		game.moderator.id = 0;
		if (isSet(game.moderator.name))
		{
			delete game.moderator.name;
		}
	}
	gameDirty();
	return result;
}

// Whether the game counts in its event and tournament. It is kept as "rating": false, a name older than
// the rating games - whether a game goes into the ratings is worked out by the site from its players.
function gameIsCounted()
{
	return !isSet(game.rating) || game.rating;
}

function gameSetIsCounted(isCounted)
{
	if (isCounted)
	{
		delete game.rating;
	}
	else
	{
		game.rating = false;
	}
	gameDirty();
}

function gameSetLang(lang)
{
	game.language = lang;
	gameDirty();
}

function gameIsNight()
{
	if (!isSet(game.time))
	{
		return false;
	}
	switch (game.time.time)
	{
	case 'start':
	case 'arrangement':
	case 'relaxed sitting':
	case 'night start':
	case 'shooting':
	case 'don':
	case 'sheriff':
	case 'night end':
		return true;
	case 'end':
		return game.winner == 'maf';
	}
	return false;
}

function gameRandomizeSeats()
{
	for (let i = 0; i < 10; ++i)
	{
		let j = Math.floor(Math.random() * 10);
		if (i != j)
		{
			let p = game.players[i];
			game.players[i] = game.players[j];
			game.players[j] = p;
		}
	}
	gameDirty();
}

function _gameRoleCounts()
{
	const roleCounts = game.players.reduce((counts, player) =>
	{
		let r = isSet(player.role) ? player.role : 'civ';
		counts[r] = (counts[r] || 0) + 1;
		return counts;
	},
	{});
	return roleCounts;
}

function _gameExpectedRoleCount(role)
{
	if (role == 'maf')
		return 2;
	if (role == 'don' || role == 'sheriff')
		return 1;
	return 6;
}

function gameAreRolesSet()
{
	const roleCounts = _gameRoleCounts();
	return roleCounts.civ == 6 && roleCounts.maf == 2 && roleCounts.sheriff == 1 && roleCounts.don == 1;
}

function gameSetRole(num, role)
{
	let player = game.players[num];
	let oldRole = isSet(player.role) ? player.role : 'civ';
	if (role != oldRole)
	{
		const roleCounts = _gameRoleCounts();
		if (roleCounts[role] >= _gameExpectedRoleCount(role) ||
			roleCounts[oldRole] <= _gameExpectedRoleCount(oldRole))
		{
			for (let i = 9; i >= 0; --i)
			{
				let p = game.players[i];
				let r = isSet(p.role) ? p.role : 'civ';
				if (r == role)
				{
					if (oldRole == 'civ')
						delete p.role;
					else
						p.role = oldRole;
					break;
				}
			}
		}
		
		if (player.role == 'civ')
			delete player.role;
		else
			player.role = role;
		
		gameDirty();
	}
}

function _gameExchangeRoles(index1, index2)
{
	let result = false;
	let p1 = game.players[index1];
	let p2 = game.players[index2];
	if (isSet(p1.role))
	{
		if (!isSet(p2.role))
		{
			p2.role = p1.role;
			delete p1.role;
			result = true;
		}
		else if (p1.role != p2.role)
		{
			let r = p1.role;
			p1.role = p2.role;
			p2.role = r;
			result = true;
		}
	}
	else if (isSet(p2.role))
	{
		p1.role = p2.role;
		delete p2.role;
		result = true;
	}
	
	if (result)
	{
		if (isSet(p1.shooting))
		{
			if (!isSet(p2.shooting))
			{
				p2.shooting = p1.shooting;
				delete p1.shooting;
			}
		}
		else if (isSet(p2.shooting))
		{
			p1.shooting = p2.shooting;
			delete p2.shooting;
		}
	}
	return result;
}

function gameExchangeRoles(index1, index2)
{
	if (_gameExchangeRoles(index1, index2))
	{
		if (_gameIsEnd())
		{
			_gameExchangeRoles(index1, index2);
			return false;
		}
		gameDirty();
	}
	return true;
}

function gameGenerateRoles()
{
	game.players[0].role = 'sheriff';
	game.players[1].role = 'don';
	game.players[2].role = game.players[3].role = 'maf';
	for (let i = 4; i < 10; ++i)
	{
		delete game.players[i].role;
	}
	for (let i = 0; i < 10; ++i)
	{
		let j = Math.floor(Math.random() * 10);
		if (i != j)
		{
			let r = game.players[i].role;
			if (game.players[j].role)
				game.players[i].role = game.players[j].role;
			else
				delete game.players[i].role;
			if (r)
				game.players[j].role = r;
			else
				delete game.players[j].role;
		}
	}
	_gameCheckEnd();
	gameDirty();
}

function _gameEnd(winner)
{
	if (!isSet(game.winner) || game.winner != winner)
	{
		game.winner = winner;
		// The round is written down with the game, game.time is not: the site checks a tie by it - see check_tie() in include/game.php.
		game.endRound = game.time.round;
		game.time = { 'time': 'end', 'round': game.time.round };
		game.endTime = Math.round((new Date()).getTime() / 1000);
	}
}

// Returns 0 if game continues; 1 on town win; 2 on mafia win; 3 on tie.
function _gameIsEnd()
{
	if (isSet(game.time) && gameAreRolesSet())
	{
		if (isSet(game.winner))
		{
			switch (game.winner)
			{
			case 'civ':
				return 1;
			case 'maf':
				return 2;
			case 'tie':
				return 3;
			}
		}
		
		let redAlive = 0;
		let blackAlive = 0;
		for (let i = 0; i < 10; ++i)
		{
			let p = game.players[i];
			if (!isSet(p.death))
			{
				if (isSet(p.role) && (p.role == 'maf' || p.role == 'don'))
				{
					++blackAlive;
				}
				else
				{
					++redAlive;
				}
			}
		}
		
		let d = _whenVotingIsDecided(game.time.round);
		if (d != null && gameCompareTimes(d, game.time) <= 0)
		{
			for (const w of d.winners)
			{
				let p = game.players[w];
				if (!isSet(p.death))
				{
					p.death = { type: 'day', round: game.time.round };
					if (isSet(p.role) && (p.role == 'maf' || p.role == 'don'))
					{
						--blackAlive;
					}
					else
					{
						--redAlive;
					}
				}
			}
		}
		
		if (blackAlive <= 0)
		{
			if (redAlive > 0)
			{
				return 1;
			}
			return 3;
		}
		
		if (blackAlive >= redAlive)
		{
			return 2;
		}

		// The night is coming with one red more than black: the black shoot and they are as many as
		// the red. By the rules where nobody waits for that shot the game is over at the end of the day -
		// when the night falls, or as soon as the last of the day dies when there is no last speech.
		if (blackAlive + 1 == redAlive &&
			gameGetRule(/*RULES_BLACK_WIN*/13) == /*RULES_BLACK_WIN_BEFORE_NIGHT*/1 &&
			(game.time.time == 'night start' || (game.time.time == 'day kill speaking' && !_gameLastSpeechExists())))
		{
			return 2;
		}
	}
	return 0;
}

function _gameCheckEnd()
{
	switch (_gameIsEnd())
	{
	case 1:
		_gameEnd('civ');
		return true;
	case 2:
		_gameEnd('maf');
		return true;
	case 3:
		_gameEnd('tie');
		return true;
	}
	return false;
}

function _gameCheckTie()
{
	let round = game.time.round - 2;
	if (gameCompareTimes(game.time, {round: game.time.round, time: 'shooting'}) <= 0)
	{
		--round;
	}
	
	if (round <= 0)
	{
		return false;
	}
	
	let lastTime = {round: round, time: 'shooting'};
	for (let i = 0; i < 10; ++i)
	{
		let p = game.players[i];
		if (isSet(p.death))
		{
			let dt = _gameGetPlayerDeathTime(i);
			if (gameCompareTimes(lastTime, dt) <= 0 && gameCompareTimes(dt, game.time) <= 0)
			{
				return false;
			}
		}
	}
	
	_gameEnd('tie');
	return true;
}

function _gameIncTimeOrder()
{
	if (isSet(game.time.order))
	{
		++game.time.order;
	}
	else
	{
		game.time.order = 1;
	}
}

function gamePlayerWarning(num)
{
	let player = game.players[num];
	gamePushState();
	_gameIncTimeOrder();
	if (!isSet(player.warnings))
	{
		player.warnings = [];
	}
	if (player.warnings.length < 4)
	{
		player.warnings.push(structuredClone(game.time));
		
		if (player.warnings.length >= 4)
		{
			_gameCheckEnd(); // we need to check is game ended before the mod kill, because mod kill can change the game result
			player.death = { round: game.time.round, type: 'warnings' };
			_gameCheckEnd();
		}
		gameDirty();
	}
}

function gamePlayerTechFoul(num)
{
	let player = game.players[num];
	gamePushState();
	_gameIncTimeOrder();
	if (!isSet(player.techFouls))
	{
		player.techFouls = [];
	}
	if (player.techFouls.length < 2)
	{
		player.techFouls.push(structuredClone(game.time));
		
		if (player.techFouls.length >= 2)
		{
			_gameCheckEnd(); // we need to check is game ended before the mod kill, because mod kill can change the game result
			player.death = { round: game.time.round, type: 'techFouls' };
			_gameCheckEnd();
		}
		gameDirty();
	}
}

function gamePlayerGiveUp(num)
{
	let player = game.players[num];
	gamePushState();
	_gameIncTimeOrder();
	_gameCheckEnd(); // we need to check is game ended before the mod kill, because mod kill can change the game result
	player.death = { 'round': game.time.round, 'type': 'giveUp', 'time': structuredClone(game.time) };
	_gameCheckEnd();
	gameDirty();
}

function gamePlayerKickOut(num)
{
	let player = game.players[num];
	gamePushState();
	_gameIncTimeOrder();
	_gameCheckEnd(); // we need to check is game ended before the mod kill, because mod kill can change the game result
	player.death = { 'round': game.time.round, 'type': 'kickOut', 'time': structuredClone(game.time) };
	_gameCheckEnd();
	gameDirty();
}

function gamePlayerTeamKickOut(num)
{
	let p = game.players[num];
	gamePushState();
	_gameIncTimeOrder();
	
	// if game is ended already there is no need to do team kick out. The result of the game should not be changed. So we replace it with a simple kickOut
	if (_gameCheckEnd())
	{
		p.death = { 'round': game.time.round, 'type': 'kickOut', 'time': structuredClone(game.time) };
	}
	else
	{
		p.death = { 'round': game.time.round, 'type': 'teamKickOut', 'time': structuredClone(game.time) };
		if (isSet(p.role) && (p.role == 'maf' || p.role == 'don'))
		{
			_gameEnd('civ');
		}
		else
		{
			_gameEnd('maf');
		}
	}
	gameDirty();
}

function gamePlayerRemoveWarning(num)
{
	let player = game.players[num];
	if (isSet(player.warnings))
	{
		let i = player.warnings.length - 1;
		if (i >= 0)
		{
			let w = player.warnings[i];
			if (gameCompareTimes(w, game.time, true) == 0 && --game.time.order == 0)
			{
				delete game.time.order;
			}
			for (let i = 0; i < 10; ++i)
			{
				if (i == num) continue;
				
				let p = game.players[i];
				if (isSet(p.warnings))
				{
					for (j = p.warnings.length - 1; j >= 0; --j)
					{
						let w1 = p.warnings[j];
						if (gameCompareTimes(w, w1, true) == 0 && w1.order > w.order)
						{
							--w1.order;
						}
						else
						{
							break;
						}
					}
				}
				if (isSet(p.death) && isSet(p.death.time) && gameCompareTimes(w, p.death.time, true) == 0 && p.death.time.order > w.order)
				{
					--p.death.time.order;
				}
			}
			
			if (player.warnings.length > 1)
				player.warnings.splice(player.warnings.length - 1, 1);
			else if (player.warnings.length == 1)
			{
				delete player.warnings;
			}
			gameDirty();
		}
	}
}

function gamePlayerRemoveTechFoul(num)
{
	let player = game.players[num];
	if (isSet(player.techFouls))
	{
		let i = player.techFouls.length - 1;
		if (i >= 0)
		{
			let w = player.techFouls[i];
			if (gameCompareTimes(w, game.time, true) == 0 && --game.time.order == 0)
			{
				delete game.time.order;
			}
			for (let i = 0; i < 10; ++i)
			{
				if (i == num) continue;
				
				let p = game.players[i];
				if (isSet(p.techFouls))
				{
					for (j = p.techFouls.length - 1; j >= 0; --j)
					{
						let w1 = p.techFouls[j];
						if (gameCompareTimes(w, w1, true) == 0 && w1.order > w.order)
						{
							--w1.order;
						}
						else
						{
							break;
						}
					}
				}
				if (isSet(p.death) && isSet(p.death.time) && gameCompareTimes(w, p.death.time, true) == 0 && p.death.time.order > w.order)
				{
					--p.death.time.order;
				}
			}
			
			if (player.techFouls.length > 1)
				player.techFouls.splice(player.techFouls.length - 1, 1);
			else if (player.techFouls.length == 1)
			{
				delete player.techFouls;
			}
			gameDirty();
		}
	}
}

function gameArrangePlayer(num, night)
{
	if (night > 0)
	{
		for (let i = 0; i < 10; ++i)
		{
			let p = game.players[i];
			if (p.arranged == night)
			{
				delete p.arranged;
			}
		}
		game.players[num].arranged = night;
	}
	else
	{
		delete game.players[num].arranged;
	}
	gameDirty();
}

function gameSetBonus(num, points, title, comment)
{
	if ((points || title) && !comment) // comment must be set if either points or title are set
	{
		return false;
	}
	
	let player = game.players[num];
	if (points)
	{
		if (title)
		{
			player.bonus = [points, title];
		}
		else
		{
			player.bonus = points;
		}
	}
	else if (title)
	{
		player.bonus = title;
	}
	else if (player.bonus)
	{
		delete player.bonus;
	}
	if (comment)
	{
		player.comment = comment;
	}
	else if (player.comment)
	{
		delete player.comment;
	}
	gameDirty();
	return true;
}

function gamePlayersCount()
{
	let count = 0;
	for (let i = 0; i < 10; ++i)
	{
		if (!isSet(game.players[i].death))
			++count;
	}
	return count;
}

function gameNextSpeaker()
{
	let nextSpeaker = -1;
	if (isSet(game.time) && game.time.time == 'speaking')
	{
		let first = gameWhoSpeaksFirst();
		let nextSpeaker = game.time.speaker - 1;
		let p;
		while (true)
		{
			if (++nextSpeaker >= 10)
			{
				nextSpeaker = 0;
			}
			if (nextSpeaker == first)
			{
				break;
			}
			if (!isSet(game.players[nextSpeaker].death))
			{
				return nextSpeaker;
			}
		}
	}
	return -1;
}

function _whenVotingIsDecided(round)
{
	let votes = [0,0,0,0,0,0,0,0,0,0];
	let killAll = 0;
	let saveAll = 0;
	let maxVotes = 0;
	let votingRound = 0;
	for (let i = 0; i < 10; ++i)
	{
		let p = game.players[i];
		if (isSet(p.voting) && p.voting.length > round)
		{
			let v = p.voting[round]
			if (isArray(v))
			{
				if (isBool(v[v.length - 1]))
				{
					if (v[v.length - 1])
					{
						++killAll;
					}
					else
					{
						++saveAll;
					}
					votingRound = Math.max(votingRound, v.length - 2);
					v = v[v.length - 2];
				}
				else
				{
					votingRound = Math.max(votingRound, v.length - 1);
					v = v[v.length - 1];
				}
			}
			if (v != null)
			{
				maxVotes = Math.max(maxVotes, ++votes[v - 1]);
			}
		}
	}
	
	winners = [];
	for (let i = 0; i < 10; ++i)
	{
		if (votes[i] == maxVotes)
		{
			winners.push(i);
		}
	}
	
	if (winners.length == 1)
	{
		// now we need to find out when the voting was actually decided
		let noms = gameGetNominees(votingRound, round);
		if (noms.length == 0)
		{
			return null;
		}
		if (noms.length == 1)
		{
			return { "round":round, "time":'voting start', "winners":winners };
		}
		for (let i = 0; i < noms.length - 2; ++i)
		{
			let n = noms[i];
			if (votes[n-1] == maxVotes)
			{
				return { "round":round, "votingRound":votingRound, "time":'voting', "nominee":n, "winners":winners }; // winners is not needed in time definition, but we use it in isVotingCanceled to avoid recalculating winners there
			}
		}
		return { "round":round, "votingRound":votingRound, "time":'voting', "nominee":noms[noms.length-2], "winners":winners };
	}
	else if (winners.length > 0 && killAll > saveAll)
	{
		return { "round":round, "votingRound":votingRound + 1, "time":'voting kill all', "winners":winners };
	}
	return null;
}

function gameIsVotingCanceled()
{
	for (let i = 0; i < 10; ++i)
	{
		let player = game.players[i];
		if (isSet(player.death))
		{
			let r = -2;
			if (player.death.type == 'warnings')
			{
				r = player.warnings[3].round;
			}
			else if (player.death.type == 'techFouls')
			{
				r = player.techFouls[1].round;
			}
			else if (player.death.type == 'giveUp' || player.death.type == 'kickOut' ||  player.death.type == 'teamKickOut')
			{
				r = player.death.round;
			}

			if (r == game.time.round)
			{
				let d = _whenVotingIsDecided(r);
				if ((d == null || gameCompareTimes(d, _gameGetPlayerDeathTime(i)) >= 0) && i != gameGetNightKill(r, true))
				{
					return true;
				}
			}
			else if (r == game.time.round - 1)
			{
				let d = _whenVotingIsDecided(r);
				if (d != null && gameCompareTimes(d, _gameGetPlayerDeathTime(i)) < 0)
				{
					// when the one who is mod-killed is also voted out, the voting is not canceked in the next round
					let votedOut = false;
					for (const w of d.winners)
					{
						if (w == i)
						{
							votedOut = true;
							break;
						}
					}
					if (!votedOut)
					{
						return true;
					}
				}
			}
		}
	}
	return false;
}

// Returns 0 if the player is not nominated; 1 - if the player is nominated; 2 - if the player is nominated by the currently speaking player.
function gameIsPlayerNominated(num)
{
	++num;
	for (let i = 0; i < 10; ++i)
	{
		let p = game.players[i];
		if (isSet(p.nominating) && game.time.round < p.nominating.length && p.nominating[game.time.round] == num)
		{
			return game.time.time == 'speaking' && game.time.speaker == i + 1 ? 2 : 1;
		}
	}
	return 0;
}

function gameNominatePlayer(num)
{
	if (game.time.time == 'speaking' && !gameIsPlayerNominated(num))
	{
		let p = game.players[game.time.speaker - 1];
		if (!isSet(p.death))
		{
			if (num < 0)
			{
				if (isSet(p.nominating) && game.time.round < p.nominating.length)
				{
					p.nominating[game.time.round] = null;
					if (_gameCutArray(p.nominating) == 0)
					{
						delete p.nominating;
					}
					gameDirty();
				}
			}
			else if (!isSet(game.players[num].death))
			{
				if (!isSet(p.nominating))
				{
					p.nominating = [];
				}
				for (let i = p.nominating.length; i <= game.time.round; ++i)
				{
					p.nominating.push(null);
				}
				p.nominating[game.time.round] = num + 1;
				gameDirty();
			}
		}
	}
}

function gameChangeNomination(num, nomNum)
{
	let p = game.players[num];
	if (nomNum < 0)
	{
		if (isSet(p.nominating) && game.time.round < p.nominating.length)
		{
			p.nominating[game.time.round] = null;
			if (_gameCutArray(p.nominating) == 0)
			{
				delete p.nominating;
			}
			gameDirty();
		}
	}
	else
	{
		++nomNum;
		for (let i = 0; i < 10; ++i)
		{
			let p1 = game.players[i];
			if (isSet(p1.nominating) && game.time.round < p1.nominating.length && p1.nominating[game.time.round] == nomNum)
			{
				if (i == num)
				{
					return;
				}
				p1.nominating[game.time.round] = null;
				while (p1.nominating.length > 0 && p1.nominating[p1.nominating.length - 1] == null)
				{
					p1.nominating.pop();
				}
				if (p1.nominating.length == 0)
				{
					delete p1.nominating;
				}
			}
		}
		
		if (!isSet(p.nominating))
		{
			p.nominating = [];
		}
		for (let i = p.nominating.length; i <= game.time.round; ++i)
		{
			p.nominating.push(null);
		}
		p.nominating[game.time.round] = nomNum;
		gameDirty();
	}
}

function gameCanLeaveOnRecord()
{
	if (isSet(game.time) && isSet(game.time.speaker))
	{
		let r = gameGetRule(/*RULES_ON_RECORD*/1);
		switch (game.time.time)
		{
		case 'night kill speaking':
			return r > /*RULES_ON_RECORD_NONE*/0;
		case 'day kill speaking':
			return r > /*RULES_ON_RECORD_NIGHT_KILLED*/1;
		case 'speaking':
			return r > /*RULES_ON_RECORD_KILLED*/2;
		case 'voting':
			return r > /*RULES_ON_RECORD_EXCEPT_SPLIT*/3;
		}
	}
	return false;
}

// num is 1 to 10 or -1 to -10. Positive values mean that player is left as town, negative - as mafia.
// The function toggles the onRecord state. If the player is already left on record with the same role, the record is removed.
function gameSetOnRecord(num)
{
	if (gameCanLeaveOnRecord())
	{
		let t = game.time.time;
		let player = game.players[game.time.speaker - 1];
		if (!isSet(player.record))
		{
			player.record = [];
		}
		else if (player.record.length > 0)
		{
			let r = player.record[player.record.length - 1];
			if (
				r.time == t && r.round == game.time.round &&
				(!isSet(r.votingRound) || !isSet(game.time.votingRouns) || r.votingRound == game.time.votingRouns))
			{
				for (let i = 0; i < r.record.length; ++i)
				{
					let n = r.record[i];
					if (n == num)
					{
						r.record.splice(i, 1);
						if (r.record.length == 0)
						{
							player.record.pop();
							if (player.record.length == 0)
							{
								delete player.record;
							}
						}
						gameDirty();
						return;
					}
					else if (n == -num)
					{
						r.record[i] = num;
						gameDirty();
						return;
					}
				}
				r.record.push(num);
				
				let max = gameGetRule(/*RULES_ON_RECORD_COUNT*/2);
				while (max > 0 && r.record.length > max)
				{
					r.record.shift();
				}
				gameDirty();
				return;
			}
		}
		let r = { time: t, round: game.time.round, record: [num]};
		if (isSet(game.time.votingRound))
		{
			r.votingRound = game.time.votingRound;
		}
		player.record.push(r);
		gameDirty();
	}
}

// num is 1 to 10.
// The function toggles the onRecord state. If the player is left as town, it toggles to mafia. If left as mafia - removes on record. If no record - leaves as town.
function gameToggleOnRecord(num)
{
	if (gameCanLeaveOnRecord())
	{
		let t = game.time.time;
		let player = game.players[game.time.speaker - 1];
		if (!isSet(player.record))
		{
			player.record = [];
		}
		else if (player.record.length > 0)
		{
			let r = player.record[player.record.length - 1];
			if (
				r.time == t && r.round == game.time.round &&
				(!isSet(r.votingRound) || !isSet(game.time.votingRouns) || r.votingRound == game.time.votingRouns))
			{
				for (let i = 0; i < r.record.length; ++i)
				{
					let n = r.record[i];
					if (n == num)
					{
						r.record[i] = -num;
						gameDirty();
						return;
					}
					if (n == -num)
					{
						r.record.splice(i, 1);
						if (r.record.length == 0)
						{
							player.record.pop();
							if (player.record.length == 0)
							{
								delete player.record;
							}
						}
						gameDirty();
						return;
					}
				}
				r.record.push(num);
				
				let max = gameGetRule(/*RULES_ON_RECORD_COUNT*/2);
				while (max > 0 && r.record.length > max)
				{
					r.record.shift();
				}
				gameDirty();
				return;
			}
		}
		let r = { time: t, round: game.time.round, record: [num]};
		if (isSet(game.time.votingRound))
		{
			r.votingRound = game.time.votingRound;
		}
		player.record.push(r);
		gameDirty();
	}
}

function gameGetNominees(votingRound, round)
{
	if (!isSet(round))
	{
		round = game.time.round;
	}
	
	if (!isSet(votingRound))
	{
		votingRound = isSet(game.time.votingRound) ? game.time.votingRound : 0;
	}
	
	let noms = [];
	if (votingRound > 0)
	{
		let votes = [0,0,0,0,0,0,0,0,0,0];
		for (let i = 0; i < 10; ++i)
		{
			let p = game.players[i];
			if (isSet(p.voting) && round < p.voting.length && p.voting[round] != null)
			{
				if (isArray(p.voting[round]))
				{
					if (votingRound <= p.voting[round].length)
					{
						++votes[p.voting[round][votingRound - 1] - 1];
					}
				}
				else if (votingRound == 1)
				{
					++votes[p.voting[round] - 1];
				}
			}
		}
		let max = 0;
		for (const v of votes)
		{
			max = Math.max(v, max);
		}
		if (max > 0)
		{
			let first = gameWhoSpeaksFirst();
			let i = first;
			do
			{
				let p = game.players[i];
				if (isSet(p.nominating) && round < p.nominating.length)
				{
					let n = p.nominating[round];
					if (votes[n-1] == max)
					{
						noms.push(n);
					}
				}
				if (++i >= 10)
				{
					i = 0;
				}
			}
			while (i != first);
		}
	}
	else
	{
		let first = gameWhoSpeaksFirst();
		let i = first;
		do
		{
			let p = game.players[i];
			if (isSet(p.nominating) && round < p.nominating.length && p.nominating[round] != null)
			{
				noms.push(p.nominating[round]);
			}
			if (++i >= 10)
			{
				i = 0;
			}
		}
		while (i != first);
	}
	if (gameGetRule(/*RULES_SPLIT_ORDER*/5) == /*RULES_SPLIT_ORDER_REVERSE*/1 && (votingRound & 1) != 0)
	{
		let beg = 0;
		let end = noms.length - 1;
		while (beg < end)
		{
			let n = noms[beg];
			noms[beg++] = noms[end];
			noms[end--] = n;
		}
	}
	return noms;
}

function gameGetVotingWinners()
{
	for (let player of game.players)
	{
		if (isSet(player.voting) && game.time.round < player.voting.length)
		{
			let v = player.voting[game.time.round];
			if (isArray(v))
			{
				if (isBool(v[v.length-1]))
					return gameGetNominees(v.length - 1);
				return gameGetNominees(v.length);
			}
			break;
		}
	}
	return gameGetNominees(1);
}

// nominee is a numer of player 1-10
function gameGetVotesCount(nominee)
{
	let count = 0;
	for (let i = 0; i < 10; ++i)
	{
		let player = game.players[i];
		if (isSet(player.voting) && game.time.round < player.voting.length)
		{
			let v = player.voting[game.time.round];
			if (
				(isNumber(v) && v == nominee) ||
				(isArray(v) && game.time.votingRound < v.length && v[game.time.votingRound] == nominee))
			{
				++count;
			}
		}
	}
	return count;
}

// voter - player who votes 0-9
// type - 0 - toggle, 1 - vote, -1 unvote
// returns 0 if nothing happens, 1 if voted; -1 if unvoted
function _gameVote(voter, type)
{
	let player = game.players[voter];
	let arr = player.voting;
	let index = game.time.round;
	if (index >= arr.length)
	{
		return 0;
	}
	if (game.time.votingRound > 0)
	{
		arr = arr[index];
		index = game.time.votingRound;
		if (index >= arr.length)
		{
			return 0;
		}
	}
	if (_gameWhoWasNominatedEarlier(game.time.round, arr[index], game.time.nominee, game.time.votingRound) < 0)
	{
		return 0;
	}
	
	if (arr[index] == game.time.nominee)
	{
		if (type <= 0)
		{
			let noms = gameGetNominees();
			if (noms[noms.length-1] != game.time.nominee)
			{
				arr[index] = noms[noms.length-1];
				return -1;
			}
		}
	}
	else if (arr[index] != game.time.nominee && type >= 0)
	{
		arr[index] = game.time.nominee;
		return 1;
	}
	return 0;
}

// voter is 0-9
// together - whether the first vote of day 0 marks the four players after the voter too. It is the
// referee's choice - see GAME_SETTINGS_SINGLE_VOTE_DAY0 in include/constants.php.
function gameVote(voter, together)
{
	if (game.time.time == 'voting' && isSet(game.time.nominee))
	{
		let result = _gameVote(voter, 0);
		if (result != 0)
		{
			// For round 0 if all players are alive and nobody voted yet - next 4 players should also vote
			if (together && result > 0 && game.time.round == 0)
			{
				let nobodyVoted = true;
				for (let i = 0; i < 10; ++i)
				{
					if (i != voter)
					{
						let player = game.players[i];
						let arr = player.voting;
						let index = game.time.round;
						if (index >= arr.length)
						{
							nobodyVoted = false;
							break;
						}
						if (game.time.votingRound > 0)
						{
							arr = arr[index];
							index = game.time.votingRound;
							if (index >= arr.length)
							{
								nobodyVoted = false;
								break;
							}
						}
						if (_gameWhoWasNominatedEarlier(game.time.round, arr[index], game.time.nominee, game.time.votingRound) <= 0)
						{
							nobodyVoted = false;
							break;
						}
					}
				}
				if (nobodyVoted)
				{
					++voter;
					for (let i = 0; i < 4; ++i)
					{
						if (voter >= 10)
						{
							voter = 0;
						}
						_gameVote(voter, 1);
						++voter;
					}
				}
			}
			gameDirty();
		}
	}
}

// num is 0-9; when num is not set - create voting for all alive players
function _gameCreateVoting(num)
{
	if (game.time.time == 'voting' && isSet(game.time.nominee))
	{
		let noms = gameGetNominees();
		if (isSet(num))
		{
			let player = game.players[num];
			if (!isSet(player.death))
			{
				if (!isSet(player.voting))
				{
					player.voting = [];
				}
				for (let i = player.voting.length; i <= game.time.round; ++i)
				{
					player.voting.push(null);
				}
				if (game.time.votingRound > 0)
				{
					if (!isArray(player.voting[game.time.round]))
					{
						player.voting[game.time.round] = [player.voting[game.time.round]];
					}
					
					let a = player.voting[game.time.round];
					for (let i = a.length; i <= game.time.votingRound; ++i)
					{
						a.push(null);
					}
					a[game.time.votingRound] = noms[noms.length - 1];
				}
				else if (noms.length > 0)
				{
					player.voting[game.time.round] = noms[noms.length - 1];
				}
			}
		}
		else
		{
			for (let i = 0; i < 10; ++i)
			{
				_gameCreateVoting(i);
			}
		}
	}
}

// vote: true - all vote for nominee; false - nobody votes for nominee
function gameVoteAll(vote)
{
	if (game.time.time == 'voting' && isSet(game.time.nominee))
	{
		let changed = false;
		for (let i = 0; i < 10; ++i)
		{
			if (!isSet(game.players[i].death) && _gameVote(i, vote ? 1 : -1) != 0)
			{
				changed = true;
			}
		}
		if (changed)
		{
			gameDirty();
		}
	}
}

function gameVoteToKillAll(voter)
{
	let player = game.players[voter];
	player.voting[game.time.round][game.time.votingRound] = !player.voting[game.time.round][game.time.votingRound];
	gameDirty();
}

function gameAllVoteToKillAll(vote)
{
	for (let player of game.players)
	{
		if (!isSet(player.death))
		{
			player.voting[game.time.round][game.time.votingRound] = vote;
		}
	}		
	gameDirty();
}

// returns an array of shots in the form [[maf1Index, maf1Shot], [maf2Index, maf2Shot], [maf3Index, maf3Shot]] all values 0-9
function gameGetShots(round)
{
	if (!isSet(round))
	{
		round = game.time.round;
	}
	
	let result = [];
	if (round > 0)
	{
		for (let i = 0; i < 10; ++i)
		{
			let player = game.players[i];
			if (isSet(player.role) && (player.role == 'maf' || player.role == 'don'))
			{
				let dt = _gameGetPlayerDeathTime(i);
				if (gameCompareTimes({round:round,time:'shooting'},dt) <= 0)
				{
					let shot = null;
					if (isSet(player.shooting) && round <= player.shooting.length && player.shooting[round - 1] != null)
					{
						shot = player.shooting[round - 1] - 1;
					}
					result.push([i, shot]);
				}
			}
		}
	}
	return result;
}

function gameShoot(target, shooter, noDirty)
{
	if (isSet(shooter))
	{
		let player = game.players[shooter];
		if (!isSet(player.shooting))
		{
			player.shooting = [];
		}
		for (let i = player.shooting.length; i < game.time.round; ++i)
		{
			player.shooting.push(null);
		}
		if (player.shooting[game.time.round - 1] != null)
		{
			player.shooting[game.time.round - 1] = null;
			if (_gameCutArray(player.shooting) == 0)
			{
				delete player.shooting;
			}
		}
		else
		{
			player.shooting[game.time.round - 1] = parseInt(target) + 1;
		}
		if (!isSet(noDirty))
		{
			gameDirty();
		}
	}
	else
	{
		for (let i = 0; i < 10; ++i)
		{
			let player = game.players[i];
			if (!isSet(player.death) && isSet(player.role) && (player.role == 'maf' || player.role == 'don'))
			{
				gameShoot(target, i, true);
			}
		}
		gameDirty();
	}
}

// Returns player index 0-9 killed in this round. 
// If raw is true it returns killed player even if they were mod-killed after being shot. When raw is false, and shot player was mod-killed - it is considered as no kill.
// -1 if nobody is killed.
function gameGetNightKill(round, raw)
{
	if (!isSet(round))
	{
		round = game.time.round;
	}
	
	if (!isSet(raw))
	{
		raw = false;
	}
	
	let killedIndex = -1;
	for (let s of gameGetShots(round))
	{
		if (s[1] == null)
		{
			return -1;
		}
		if (killedIndex < 0)
		{
			killedIndex = s[1];
		}
		else if (killedIndex != s[1])
		{
			return -1;
		}
	}
	if (killedIndex >= 0 && !raw)
	{
		let p = game.players[killedIndex];
		if (isSet(p.death) && p.death.type != 'day' && p.death.type != 'night')
		{
			return -1;
		}
	}
	return killedIndex;
}

// returns true if players voted to kill all in this round
function _gameKillAll()
{
	let killAll = 0;
	for (const player of game.players)
	{
		if (!isSet(player.death))
		{
			if (player.voting[game.time.round][game.time.votingRound])
			{
				++killAll;
			}
			else
			{
				--killAll;
			}
		}
	}
	return killAll > 0;
}

function _gameIsAlive(who)
{
	for (player of game.players)
	{
		if (isSet(player.role) && player.role == who)
		{
			if (!isSet(player.death) || (player.death.type == 'night' && player.death.round == game.time.round))
			{
				return true;
			}
		}
	}
	return false;
}

function gameIsDonAlive()
{
	return _gameIsAlive('don');
}

function gameIsSheriffAlive()
{
	return _gameIsAlive('sheriff');
}

// index 0-9
function gameDonCheck(index)
{
	let dirty = false;
	for (let i = 0; i < 10; ++i)
	{
		let p = game.players[i];
		if (i != index && isSet(p.don) && p.don == game.time.round)
		{
			delete p.don;
			dirty = true;
		}
	}
	if (index >= 0)
	{
		let player = game.players[index];
		if (!isSet(player.don))
		{
			player.don = game.time.round;
			dirty = true;
		}
	}
	if (dirty)
	{
		gameDirty();
	}
}

// index 0-9
function gameSheriffCheck(index)
{
	let dirty = false;
	for (let i = 0; i < 10; ++i)
	{
		let p = game.players[i];
		if (i != index && isSet(p.sheriff) && p.sheriff == game.time.round)
		{
			delete p.sheriff;
			dirty = true;
		}
	}
	if (index >= 0)
	{
		let player = game.players[index];
		if (!isSet(player.sheriff))
		{
			player.sheriff = game.time.round;
			dirty = true;
		}
	}
	if (dirty)
	{
		gameDirty();
	}
}

function gameSetLegacy(index)
{
	for (let i = 0; i < 10; ++i)
	{
		let player = game.players[i];
		if (isSet(player.death) && player.death.type == 'night' && player.death.round == 1)
		{
			if (++index > 0)
			{
				if (!isSet(player.legacy))
				{
					player.legacy = [];
				}
				let j = 0;
				for (; j < player.legacy.length; ++j)
				{
					if (player.legacy[j] == index)
					{
						break;
					}
				}
				if (j < player.legacy.length)
				{
					player.legacy.splice(j, 1);
					if (player.legacy.length == 0)
					{
						delete player.legacy;
					}
				}
				else
				{
					player.legacy.push(index);
					if (player.legacy.length > 3)
					{
						player.legacy.splice(0, player.legacy.length - 3);
					}
				}
				gameDirty();
			}
			else if (isSet(player.legacy))
			{
				delete player.legacy;
				gameDirty();
			}
			break;
		}
	}
}

function gameIsInLegacy(index)
{
	++index;
	for (let i = 0; i < 10; ++i)
	{
		let player = game.players[i];
		if (isSet(player.death) && player.death.type == 'night' && player.death.round == 1)
		{
			if (isSet(player.legacy))
			{
				for (let n of player.legacy)
				{
					if (n == index)
					{
						return true;
					}
				}
			}
			break;
		}
	}
	return false;
}

function gameIsPlayerAtTheTable(index)
{
	if (!isSet(game.time))
	{
		return false;
	}

	let player = game.players[index];
	if (!isSet(player.death))
	{
		return true;
	}
	
	if (player.death.round != game.time.round)
	{
		return false;
	}
	
	switch (game.time.time)
	{
	case 'night kill speaking':
	case 'don':
	case 'sheriff':
		if (player.death.type == 'night')
		{
			return true;
		}
		break;
	case 'day kill speaking':
		if (player.death.type == 'day')
		{
			if (game.time.speaker == index + 1)
			{
				return true;
			}
			
			let noms = gameGetNominees();
			for (let n of noms)
			{
				if (n == index + 1)
				{
					return false;
				}
				if (n == game.time.speaker)
				{
					return true;
				}
			}
		}
		break;
	case 'end':
		if (player.death.type == 'night' || player.death.type == 'day')
		{
			let dt = _gameGetPlayerDeathTime(index);
			for (let i = 0; i < 10; ++i)
			{
				if (i != index)
				{
					let p = game.players[i];
					if (isSet(p.death))
					{
						if (gameCompareTimes(_gameGetPlayerDeathTime(i), dt) > 0)
						{
							return false;
						}
					}
				}
			}
			return true;
		}
		break;
	}
	return false;
}

function gameBugReport(txt, onSuccess)
{
	json.post('api/ops/game.php', { op: 'report_bug', event_id: game.eventId, table_num: game.tableNum, game_num: game.gameNum, comment: txt}, onSuccess);
}

function gameCanGoNext()
{
	if (isSet(game.time) && game.time.time == 'start' && !gameAreRolesSet())
	{
		return false;
	}
	return true;
}

function gameCanGoBack()
{
	return log.length > 0;
}

function gameHasFeature(letter)
{
	return !isSet(game.features) || game.features.includes(letter);
}

function gameSetFeature(letter, on)
{
	if (!isSet(game.features))
	{
		game.features = DEFAULT_FEATURES;
	}
	
	if (!on)
	{
		let features = game.features.replace(letter, '');
		if (features != game.features)
		{
			game.features = features;
			gameDirty(true);
		}
	}
	else if (!game.features.includes(letter))
	{
		game.features += letter;
		gameDirty(true);
	}
}

function gameGetRule(ruleIndex)
{
	return game.rules.substr(ruleIndex, 1);
}

function _gameLastSpeechExists()
{
	return gameGetRule(/*RULES_GAME_END_SPEECH*/10) == /*RULES_GAME_END_SPEECH_YES*/0;
}

function _gameCanStartVoting()
{
	if (gameIsVotingCanceled())
	{
		return false;
	}
	
	let noms = gameGetNominees();
	if (noms.length == 0 || (noms.length == 1 && game.time.round == 0))
	{
		return gameGetRule(/*RULES_FIRST_DAY_VOTING*/4) == /*RULES_FIRST_DAY_VOTING_TO_TALK*/1;
	}
	return true;
}

function _gameIsVotingToKill()
{
	return game.time.round >= 0 || gameGetRule(/*RULES_FIRST_DAY_VOTING*/4) != /*RULES_FIRST_DAY_VOTING_STANDARD*/1;
}

function _gameCanKillAll(winners)
{
	let numPlayers = gameGetNumPlayers();
	if (numPlayers == 9 && winners.length == 3)
	{
		let r = gameGetRule(/*RULES_SPLIT_ON_NINE*/8);
		return r != /*RULES_SPLIT_ON_NINE_NO*/1 && (r != /*RULES_SPLIT_ON_NINE_AFTER1*/2 || game.time.round > 1);
	}
	
	if (numPlayers == 4 && winners.length == 2)
	{
		return gameGetRule(/*RULES_SPLIT_ON_FOUR*/7) == /*RULES_SPLIT_ON_FOUR_ALLOWED*/0;
	}

	if (winners.length == numPlayers)
	{
		return gameGetRule(/*RULES_KILL_ALL*/6) == /*RULES_KILL_ALL_DRAW*/1;
	}
	return true;
}

function gameGetNumPlayers()
{
	let count = 0;
	for (let p of game.players)
	{
		if (!isSet(p.death))
		{
			++count;
		}
	}
	return count;
}

function gameNext()
{
	if (gameCanGoNext())
	{
		gamePushState();
		// Where the run of Next presses this one is in started: the index in the log of the game as it was before
		// the first of them - after whatever was done last. A game the moderator stopped entering - a team that
		// gave up and the moderator only clicks it to the end - comes to a tie in a few rounds, and the tie is put
		// to the moderator by it - see gameTieByNexts(). It is set at the end, after any Next called from inside
		// this one, which counts in the same run.
		let prev = log[log.length - 1];
		let nextsFrom = isSet(prev.nextsFrom) ? prev.nextsFrom : log.length - 1;
		if (!isSet(game.time))
		{
			game.time = { time: 'start', round: 0 };
			if (!isSet(game.startTime))
			{
				game.startTime = Math.round((new Date()).getTime() / 1000);
			}
		}
		else 
		{
			if (isSet(game.time.order))
			{
				delete game.time.order;
			}
			switch (game.time.time)
			{
			case 'start':
				game.time.time = 'arrangement';
				break;
			case 'arrangement':
				game.time.time = 'relaxed sitting';
				break;
			case 'relaxed sitting':
				game.time.time = 'speaking';
				game.time.speaker = gameWhoSpeaksFirst() + 1;
				break;
			case 'night kill speaking':
				game.time = { time: 'speaking', round: game.time.round, speaker: (gameWhoSpeaksFirst() + 1) };
				if (_gameLastSpeechExists())
				{
					_gameCheckEnd();
				}
				break;
			case 'speaking':
				let first = gameWhoSpeaksFirst();
				do
				{
					if (++game.time.speaker > 10)
					{
						game.time.speaker = 1;
					}
					if (game.time.speaker == first + 1)
					{
						if (_gameCanStartVoting())
						{
							game.time = { round: game.time.round, time: 'voting start' };
						}
						else
						{
							game.time = { round: game.time.round + 1, time: 'night start' };
						}
						break;
					}
				}
				while (isSet(game.players[game.time.speaker - 1].death));
				break;
			case 'voting start':
				if (_gameCanStartVoting())
				{
					game.time = { round: game.time.round, time: 'voting', votingRound: 0, nominee: gameGetNominees()[0] };
					_gameCreateVoting();
				}
				else
				{
					game.time = { round: game.time.round + 1, time: 'night start' };
				}
				break;
			case 'voting':
				if (gameIsVotingCanceled())
				{
					game.time = { round: game.time.round + 1, time: 'night start' };
				}
				else if (isSet(game.time.nominee))
				{
					let noms = gameGetNominees();
					let i = 1;
					for (; i < noms.length; ++i)
					{
						if (noms[i-1] == game.time.nominee)
						{
							game.time.nominee = noms[i];
							break;
						}
					}
					if (i >= noms.length)
					{
						let winners = gameGetNominees(game.time.votingRound + 1);
						if (winners.length == 1)
						{
							let player = game.players[winners[0] - 1];
							let r = gameGetRule(/*RULES_FIRST_DAY_VOTING*/4);
							game.time = { time: 'day kill speaking', speaker: winners[0], round: game.time.round };
							if (isSet(player.death) && player.death.type != 'day' && player.death.type != 'night')
							{
								gameNext(); // skip this speech, go next - the player is dead already
							}
							else if (game.time.round > 0 || r == /*RULES_FIRST_DAY_VOTING_STANDARD*/0 || (r == /*RULES_FIRST_DAY_VOTING_BREAKING_TO_THEMSELF*/3 && (isArray(player.voting[0]) ? player.voting[0][player.voting[0].length - 1] : player.voting[0]) == winners[0]))
							{
								player.death = { type: 'day', round: game.time.round };
								if (!_gameLastSpeechExists())
								{
									_gameCheckEnd();
								}
							}
							else if (r == /*RULES_FIRST_DAY_VOTING_NO_BREAKING*/2 || r == /*RULES_FIRST_DAY_VOTING_NO_KILLING*/4)
							{
								game.time = { round: game.time.round + 1, time: 'night start' };
							}
						}
						else if (game.time.votingRound > 0 && winners.length == noms.length)
						{
							if (_gameCanKillAll(winners))
							{
								game.time = { time: 'voting kill all', round: game.time.round, votingRound: game.time.votingRound + 1 };
								for (let player of game.players)
								{
									if (!isSet(player.death))
									{
										player.voting[game.time.round].push(false);
									}
								}
							}
							else
							{
								game.time = { round: game.time.round + 1, time: 'night start' };
							}
						}
						else
						{
							delete game.time.nominee;
							game.time.speaker = winners[0];
							++game.time.votingRound;
						}
					}
				}
				else // isSet(game.time.speaker) should always be true
				{
					let noms = gameGetNominees();
					let i = noms.length;
					for (i = 1; i < noms.length; ++i)
					{
						if (noms[i-1] == game.time.speaker)
						{
							game.time.speaker = noms[i];
							break;
						}
					}
					if (i >= noms.length)
					{
						if (game.time.round == 0 && gameGetRule(/*RULES_FIRST_DAY_VOTING*/4) == /*RULES_FIRST_DAY_VOTING_NO_KILLING*/4)
						{
							// Nobody can leave the table on the first day, so the split is not revoted: after the speeches the night falls.
							game.time = { round: game.time.round + 1, time: 'night start' };
						}
						else
						{
							delete game.time.speaker;
							game.time.nominee = noms[0];
							_gameCreateVoting();
						}
					}
				}
				break;
			case 'voting kill all':
				if (gameIsVotingCanceled())
				{
					game.time = { round: game.time.round + 1, time: 'night start' };
				}
				else if (_gameKillAll())
				{
					let noms = gameGetNominees();
					console.log('Noms', noms);
					for (nom of noms)
					{
						let p = game.players[nom - 1];
						if (!isSet(p.death))
						{
							p.death = { type: 'day', round: game.time.round };
						}
					}
					let n = noms[0];
					let player = game.players[n-1];
					game.time = { time: 'day kill speaking', round: game.time.round, speaker: n };
					if (player.death.type != 'day' && player.death.type != 'night')
					{
						gameNext(); // skip this speech, go next - the player is dead already
					}
					else if (!_gameLastSpeechExists())
					{
						_gameCheckEnd();
					}
				}
				else
				{
					game.time = { time: 'night start', round: game.time.round + 1 };
				}
				break;
			case 'day kill speaking':
			{
				noms = gameGetVotingWinners();
				let i = 0;
				for (; i < noms.length; ++i)
				{
					if (noms[i] == game.time.speaker)
					{
						break;
					}
				}
				if (i < noms.length - 1)
				{
					let num = noms[i+1];
					let player = game.players[num-1];
					game.time.speaker = num;
					if (player.death.type != 'day' && player.death.type != 'night')
					{
						gameNext(); // skip this speech, go next - the player is dead already
					}
				}
				else
				{
					game.time = { time: 'night start', round: game.time.round + 1 };
					if (_gameLastSpeechExists())
					{
						_gameCheckEnd();
					}
				}
				break;
			}
			case 'night start':
				game.time.time = 'shooting';
				for (let i = 0; i < 10; ++i)
				{
					let p = game.players[i];
					if (isSet(p.arranged) && p.arranged == game.time.round)
					{
						for (let j = 0; j < 10; ++j)
						{
							let p1 = game.players[j];
							if (!isSet(p1.death) && isSet(p1.role) && (p1.role == 'maf' || p1.role == 'don'))
							{
								gameShoot(i, j, true);
							}
						}
						break;
					}
				}
				break;
			case 'shooting':
			{
				game.time.time = 'don';
				let killed = gameGetNightKill();
				if (killed >= 0)
				{
					game.players[killed].death = { type: 'night', round: game.time.round };
					if (!_gameLastSpeechExists())
					{
						_gameCheckEnd();
					}
				}
				else
				{
					_gameCheckTie();
				}
				break;
			}
			case 'don':
				game.time.time = 'sheriff';
				break;
			case 'sheriff':
				if (gameIsStreaming())
				{
					game.time = { time: 'night end', round: game.time.round };
					break;
				}
				// no break by purpose
			case 'night end':
			{
				let killed = gameGetNightKill();
				if (killed >= 0)
				{
					game.time = { time: 'night kill speaking', round: game.time.round, speaker: killed + 1 };
				}
				else
				{
					game.time = { time: 'speaking', round: game.time.round, speaker: gameWhoSpeaksFirst() + 1 };
				}
				break;
			}
			case 'end':
				// remove temporary fields
				let time = game.time;
				delete game.time;
				let pause = game.pause; // a pause is the stream's business and not a part of the game played
				delete game.pause;
				let nexts = game.nextsFrom;
				delete game.nextsFrom;

				_runSaving = false; // stop saving current game
				json.post('api/ops/game.php', { op: 'create', json: JSON.stringify(game) }, function()
				{
					delete localStorage['game'];
					goTo({game_num:undefined, demo:undefined});
				},
				function (message, data)
				{
					// restore temporary fields
					game.time = time;
					if (isSet(pause))
					{
						game.pause = pause;
					}
					if (isSet(nexts))
					{
						game.nextsFrom = nexts;
					}

					_runSaving = true; // resume saving current game in case of error
					// And what the site said is shown. Returning true here told the waiter to keep
					// it to itself, so a game that would not go in - the number already played, the
					// game taken over - went quiet: the screen simply stayed where it was and the
					// moderator had no way of knowing the game had not been written down.
					return false;
				});
				return; // Bypass gameDirty() - it is not needed any more
			}
		}
		if (isSet(game.time) && game.time.time == 'night start')
		{
			// Whoever has died, the night falls here, and by the rules where the black win before the
			// night this is where they win - see _gameIsEnd().
			_gameCheckEnd();
		}
		game.nextsFrom = nextsFrom;
		gameDirty(true);
	}
}

// The game has just come to a tie by the moderator pressing Next and nothing else since before the last day: the
// mafia missed three nights running with nobody leaving the table, and nothing was entered all that time. It is
// how a game looks when a team gave up and the moderator only clicked the game to its end - game 29940 is one -
// so the moderator is asked which it was - see uiNext(). Returns the game as it was before the first of those
// Next presses - where the last thing was done - or null when the game did not come to a tie that way.
function gameTieByNexts()
{
	if (!isSet(game.time) || game.time.time != 'end' || game.winner != 'tie' || !isSet(game.nextsFrom) || game.nextsFrom >= log.length)
	{
		return null;
	}
	let g = log[game.nextsFrom];
	if (g == null || !isSet(g.time) || gameCompareTimes(g.time, { round: game.time.round - 1, time: 'night kill speaking' }) >= 0)
	{
		return null;
	}
	return g;
}

// The moderator said the tie of gameTieByNexts() was a team giving up. The game goes back to where the Next presses
// started - where the last thing was done - and every player of the team who is still at the table gives up there,
// one after another, as gamePlayerGiveUp() does it. The other team wins. Back goes to before the giving up.
// black - true when the mafia gave up, false when the town did.
function gameTeamGivesUp(black)
{
	let g = gameTieByNexts();
	if (g == null)
	{
		return;
	}

	// Parameters that can not be reverted - see gameBack()
	let rating = !isSet(game.rating) || game.rating;
	let features = isSet(game.features) ? game.features : DEFAULT_FEATURES;
	let streaming = gameIsStreaming();
	let pause = game.pause;

	log.length = game.nextsFrom;
	lastSaved = Math.min(lastSaved, log.length);
	game = structuredClone(g);
	game.streaming = streaming;
	game.features = features;
	game.rating = rating;
	if (game.rating)
	{
		delete game.rating;
	}
	if (isSet(pause))
	{
		game.pause = pause;
	}
	else
	{
		delete game.pause;
	}
	delete game.nextsFrom;

	gamePushState();
	for (let i = 0; i < 10; ++i)
	{
		let p = game.players[i];
		if (!isSet(p.death) && (isSet(p.role) && (p.role == 'maf' || p.role == 'don')) == black)
		{
			_gameIncTimeOrder();
			p.death = { 'round': game.time.round, 'type': 'giveUp', 'time': structuredClone(game.time) };
		}
	}
	_gameCheckEnd();
	gameDirty();
}

// Whether the game is on a stream. It lengthens the end of the night by a step, so that the
// stream can show the night before the moderator says what came of it.
//
// What makes it a streamed game is that its table switches the OBS scenes by the phase of the
// game. There used to be a switch of its own for this, on the round and on the tournament, and
// two switches that can disagree are one too many: a table that is having its scenes switched
// by the game is on a stream by the same token. The game is given the answer when it starts
// (see the get_current op of api/ops/game.php) and told about it again whenever it changes
// while the game is being played (see sceneButtonsRead() in game.php).
//
// Asked before the game has come from the site too, the way gameIsPaused() is: the page puts
// its question to the site about the scenes as soon as it opens and does not wait for the game
// to arrive - see sceneButtonsStart() in game.php.
function gameIsStreaming()
{
	return isSet(game) && game != null && isSet(game.streaming) && game.streaming;
}

function gameSetStreaming(on)
{
	// And there is nothing to set it on until then. Nothing is lost by saying nothing: the
	// table is asked again every few seconds, and a game that has just arrived was given the
	// answer when it was made.
	if (!isSet(game) || game == null)
	{
		return;
	}
	on = !!on;
	if (gameIsStreaming() != on)
	{
		game.streaming = on;
		gameDirty(true);
	}
}

// The referee stopping the game - a video review, a microphone that does not work. It is not a
// step of the game: the game stays in the phase it was in and goes on from there when the pause
// is over, so it is not put into the log and Back does not take it away. What it does is the
// stream's business - the scene set against a pause comes up and the overlays draw a curtain
// saying the game is paused (see stream_game_scene() in include/stream.php and pauseCover() in
// plugins/obs/obs.js) - and the game itself only says so on its screen.
//
// reason - 'video', 'tech' or '' for a pause the referee does not explain.
function gamePause(reason)
{
	game.pause = { reason: reason };
	gameDirty(true);
}

function gameResume()
{
	if (isSet(game.pause))
	{
		delete game.pause;
		gameDirty(true);
	}
}

// Asked before the game has come from the site too: the stream settings can answer first.
function gameIsPaused()
{
	return isSet(game) && game != null && isSet(game.pause);
}

function gameBack()
{
	if (gameCanGoBack())
	{
		let g = null;
		while (log.length > 0 && g == null)
		{
			g = log[log.length-1];
			log.pop();
		}
		if (g != null)
		{
			// Parameters that can not be reverted
			let rating = !isSet(game.rating) || game.rating;
			let features = isSet(game.features) ? game.features : DEFAULT_FEATURES;
			let streaming = gameIsStreaming();
			let pause = game.pause;

			game = g;

			// restore non-revertable parameters
			game.streaming = streaming;
			game.features = features;
			game.rating = rating;
			if (game.rating)
				delete game.rating;
			if (isSet(pause))
				game.pause = pause;
			else
				delete game.pause;
		}
		lastSaved = Math.min(lastSaved, log.length);
		gameDirty(true);
	}
}

