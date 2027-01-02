//-----------------------------------------------------------
// The voice of the game. The device says aloud what the referee would: the night count for the shot of
// the mafia, who gets the floor, how the voting goes, the night and the morning, warnings and kick-outs,
// the don and the sheriff waking up. It is the speech synthesis of the browser - no recordings - in the
// language of the game, with the phrases from voice_<lang>.js.
//
// It is off unless the referee turns it on, on this device: in the settings of the game, kept in
// the local storage. Ok of the settings is a touch, and the touch is what lets Safari speak at all.
//
// What to say is found by comparing the game before and after every change of it - voiceOnChange() is
// called from _uiRender() - so it does not matter which button or key made the change. Only a step
// forward is said: one that pushed the game into the log. Back, and the first drawing after the page is
// loaded, say nothing.
//
// Phrases never cut each other: one that comes while another is being said waits for it - the night
// count included, so the don wakes up after "number 10" even if the referee went on before it.
//
// When the game comes to a new moment - Next - what it came to is said at once only if the timer starts
// automatically (the settings of the game). Otherwise it waits for the referee to press the timer
// button, and is lost if the game goes on without it. See voiceOnTimerStart(). What answers a button of
// the referee - a nomination, a warning, a kick-out - is said at once either way.
//-----------------------------------------------------------
var _voiceOn = false;
var _voiceHolding = false; // the phrases being found now wait for the timer button - see _voiceTime()
var _voiceHeld = []; // the phrases waiting for the timer button: items of _voiceQueue
var _voiceMoment = false; // the phrases being found now are of what the game came to - see voiceOnChange()
var _voiceMomentLast = null; // the last of them: the timer starts when it is said - see voiceOnTimerStart()
var _voiceItem = null; // the item of _voiceQueue being said
var _voiceSnap = null; // what the game was the last time it was drawn - see _voiceSnapshot()
var _voiceQueue = []; // { text, lang, afterStart, afterEnd } - see _voiceAdd()
var _voiceBusy = false;
var _voiceUtterance = null; // the one being said: Chrome drops the events of an utterance nobody holds
var _voiceTimer = null;
var _voiceWait = null; // the timeout before the next phrase of the night count
var _voiceLastStart = 0;
var _voiceLastEnd = 0;

const VOICE_COUNT_STEP = 1500; // a number of the night count every 1.5 seconds
var _voiceNumberMs = 900; // how long "number N" of the count takes on this device, from speak() to its end: measured every time it is said

function _voiceSupported()
{
	return typeof window.speechSynthesis != "undefined" && typeof window.SpeechSynthesisUtterance != "undefined";
}

// The phrases of the language of the game; of the page when the game has none or it is not one of ours.
function _voicePhrases()
{
	if (typeof _voice == "undefined")
	{
		return null;
	}
	if (isSet(game) && isSet(game.language) && isSet(_voice[game.language]))
	{
		return _voice[game.language];
	}
	if (typeof _voicePageLang != "undefined" && isSet(_voice[_voicePageLang]))
	{
		return _voice[_voicePageLang];
	}
	return _voice["en"];
}

// A phrase with {1}, {2}... put in.
function _voiceText(key)
{
	let p = _voicePhrases();
	if (p == null || !isSet(p[key]))
	{
		return null;
	}
	let text = p[key];
	for (let i = 1; i < arguments.length; ++i)
	{
		text = text.split('{' + i + '}').join(arguments[i]);
	}
	return text;
}

function _voiceVotes(n)
{
	let p = _voicePhrases();
	return p != null ? p.votes(n) : '' + n;
}

// How good a voice sounds, as far as its name tells: the neural voices of Edge ("Natural"), the better
// ones of Safari ("Enhanced", "Premium", "Siri") and the voices of Google in Chrome are much less of a
// robot than the plain voices of the system.
function _voiceRank(v)
{
	let n = v.name.toLowerCase();
	let r = 0;
	if (n.indexOf('natural') >= 0 || n.indexOf('neural') >= 0)
	{
		r += 8;
	}
	if (n.indexOf('enhanced') >= 0 || n.indexOf('premium') >= 0 || n.indexOf('siri') >= 0)
	{
		r += 6;
	}
	if (n.indexOf('google') >= 0)
	{
		r += 4;
	}
	if (v['default'])
	{
		r += 1;
	}
	return r;
}

// The voices of the device for a language - "ru", "uk", "en" - the best first. localOnly - only the ones
// that work without the internet.
function _voicesOf(lang, localOnly)
{
	let list = [];
	if (!_voiceSupported())
	{
		return list;
	}
	for (let v of window.speechSynthesis.getVoices())
	{
		let l = v.lang.toLowerCase().replace('_', '-');
		if ((l == lang || l.indexOf(lang + '-') == 0) && (!localOnly || v.localService))
		{
			list.push(v);
		}
	}
	list.sort(function(a, b) { return _voiceRank(b) - _voiceRank(a); });
	return list;
}

// The voice for a language: the one picked in the settings of the game on this device - see voiceSettingsShow() -
// or else the best one. Null if the device has none.
function _voiceFind(lang, localOnly)
{
	let list = _voicesOf(lang, localOnly);
	let picked = typeof localStorage == "object" ? localStorage['voice-' + lang] : null;
	if (picked)
	{
		for (let v of list)
		{
			if (v.voiceURI == picked)
			{
				return v;
			}
		}
	}
	return list.length > 0 ? list[0] : null;
}

// How fast it speaks: 1 is the speed of the voice itself.
function _voiceRate()
{
	let r = typeof localStorage == "object" ? parseFloat(localStorage['voice-rate']) : NaN;
	return isNaN(r) || r <= 0 ? 1 : r;
}

// How loud it speaks: 1 is the full volume of the device. A browser may not let it be turned (Safari on an iPad).
function _voiceVolume()
{
	let v = typeof localStorage == "object" ? parseFloat(localStorage['voice-volume']) : NaN;
	return isNaN(v) || v <= 0 || v > 1 ? 1 : v;
}

// Puts a phrase at the end of the queue. It starts when the one before it is over, and not earlier than
// afterStart ms after that one started and afterEnd ms after it ended - this is what keeps the night count
// even.
// count - a number of the night count; countGap - its second number. See _voiceCount().
function _voiceAdd(text, afterStart, afterEnd, count, countGap)
{
	if (text == null || text == '')
	{
		return;
	}
	let p = _voicePhrases();
	let item = { text: text, lang: p != null ? p.speechLang : 'en', afterStart: afterStart ? afterStart : 0, afterEnd: afterEnd ? afterEnd : 0, count: count ? true : false, countGap: countGap ? true : false };
	if (_voiceMoment)
	{
		_voiceMomentLast = item;
	}
	if (_voiceHolding)
	{
		_voiceHeld.push(item);
		return;
	}
	_voiceQueue.push(item);
	_voiceNext();
}

function _voiceSay(key)
{
	_voiceAdd(_voiceText.apply(null, arguments));
}

function _voiceDone(utterance)
{
	if (utterance != _voiceUtterance)
	{
		return; // the safety timer or the other event came first
	}
	_voiceUtterance = null;
	if (_voiceTimer != null)
	{
		clearTimeout(_voiceTimer);
		_voiceTimer = null;
	}
	_voiceBusy = false;
	_voiceLastEnd = Date.now();

	let item = _voiceItem;
	_voiceItem = null;
	if (item != null && _voiceQueue[0] !== item) // not put back to be said by another voice - see onerror in _voiceNext()
	{
		_voiceSaid(item);
	}
	_voiceNext();
}

// An item of the queue is over - said, or thrown away. If the timer waits for it, it starts.
function _voiceSaid(item)
{
	item.done = true;
	if (isSet(item.then))
	{
		let then = item.then;
		delete item.then;
		then();
	}
}

function _voiceNext()
{
	if (_voiceBusy || _voiceQueue.length == 0 || !_voiceSupported())
	{
		return;
	}

	let item = _voiceQueue[0];
	let afterEnd = item.afterEnd;
	if (item.countGap)
	{
		// The second number of the count, after the long phrase with the first one in it. The numbers after it
		// start VOICE_COUNT_STEP after each other, which is a silence of VOICE_COUNT_STEP less one number between
		// them - and so is this one.
		afterEnd = Math.min(Math.max(VOICE_COUNT_STEP - _voiceNumberMs, 200), VOICE_COUNT_STEP);
	}
	let wait = Math.max(_voiceLastStart + item.afterStart, _voiceLastEnd + afterEnd) - Date.now();
	if (wait > 0)
	{
		_voiceBusy = true;
		_voiceWait = setTimeout(function()
		{
			_voiceWait = null;
			_voiceBusy = false;
			_voiceNext();
		}, wait);
		return;
	}
	_voiceQueue.shift();

	let u = new SpeechSynthesisUtterance(item.text);
	u.lang = item.lang == 'uk' ? 'uk-UA' : (item.lang == 'ru' ? 'ru-RU' : 'en-US');
	u.rate = isSet(item.rate) && !isNaN(item.rate) ? item.rate : _voiceRate();
	// times the volume of the whole game - see uiVolume() in game-ui.js
	u.volume = (isSet(item.volume) && item.volume > 0 && item.volume <= 1 ? item.volume : _voiceVolume()) * uiVolume();
	let v = isSet(item.voice) ? item.voice : _voiceFind(item.lang, item.local);
	if (v != null)
	{
		u.voice = v;
	}
	u.onend = function()
	{
		if (item.count && u == _voiceUtterance)
		{
			_voiceNumberMs = Date.now() - _voiceLastStart;
		}
		_voiceDone(u);
	};
	u.onerror = function(e)
	{
		// A voice from the internet with no internet in the hall: the phrase is said again by a voice of the
		// device itself, rather than lost.
		if (u == _voiceUtterance && !item.local && u.voice && !u.voice.localService && e.error != 'canceled' && e.error != 'interrupted')
		{
			item.local = true;
			item.voice = undefined;
			item.afterStart = item.afterEnd = 0;
			item.countGap = false;
			_voiceQueue.unshift(item);
		}
		_voiceDone(u);
	};

	_voiceBusy = true;
	_voiceUtterance = u;
	_voiceItem = item;
	_voiceLastStart = Date.now();
	// When the browser says nothing about the end - Chrome and Safari both do that now and then - the
	// queue does not stop for good: the phrase is taken as said after much longer than it could take.
	_voiceTimer = setTimeout(function() { _voiceDone(u); }, 3000 + item.text.length * 150);
	window.speechSynthesis.speak(u);
}

function _voiceClear()
{
	let dropped = _voiceQueue;
	if (_voiceItem != null)
	{
		dropped.unshift(_voiceItem);
	}
	_voiceQueue = [];
	_voiceItem = null;
	if (_voiceSupported())
	{
		window.speechSynthesis.cancel();
	}
	_voiceUtterance = null;
	if (_voiceTimer != null)
	{
		clearTimeout(_voiceTimer);
		_voiceTimer = null;
	}
	if (_voiceWait != null)
	{
		clearTimeout(_voiceWait); // or it would start the next phrase over one being said
		_voiceWait = null;
	}
	_voiceBusy = false;
	// a timer waiting for one of them is not left waiting for good
	for (let item of dropped)
	{
		_voiceSaid(item);
	}
}

// Back, Pause of the timer, the pause of the game: whatever the voice says or is about to say is stopped, and
// what waits for the timer button is thrown away. A timer that waits for the voice does not start.
function voiceStop()
{
	for (let item of _voiceQueue)
	{
		delete item.then;
	}
	if (_voiceItem != null)
	{
		delete _voiceItem.then;
	}
	_voiceClear();
	_voiceHeld = [];
	_voiceMomentLast = null;
	timer.unwait();
}

function _voiceLang()
{
	let p = _voicePhrases();
	return p != null ? p.speechLang : 'en';
}

// The name of a voice without what every voice of the list says: "Microsoft Светлана Online (Natural) -
// Russian (Russia)" is "Светлана (Natural)".
function _voiceName(v)
{
	let n = v.name.replace(/^Microsoft\s+/, '').replace(/\s+-\s+[^-]*$/, '').replace(/\s+Online\b/, '');
	return n != '' ? n : v.name;
}

// The voices of the language of the game in the settings. Chrome gives them a moment after the page is
// loaded, so this is done again when they come.
function _voiceFillVoices()
{
	let sel = $('#form-voice');
	if (sel.length == 0)
	{
		return;
	}
	let lang = _voiceLang();
	let list = _voicesOf(lang, false);
	let cur = _voiceFind(lang, false);
	let html = '';
	for (let v of list)
	{
		html += '<option value="' + v.voiceURI.replace(/"/g, '&quot;') + '"' + (cur != null && v.voiceURI == cur.voiceURI ? ' selected' : '') + '>' + $('<div>').text(_voiceName(v)).html() + '</option>';
	}
	sel.html(html);
	$('#form-voice-none').toggle(list.length == 0);
}

function _voicePicked()
{
	let uri = $('#form-voice').val();
	for (let v of _voicesOf(_voiceLang(), false))
	{
		if (v.voiceURI == uri)
		{
			return v;
		}
	}
	return null;
}

// The button in the settings: says a phrase of the game by the voice, at the speed and the volume picked there,
// before they are kept - the volume times that of the whole game, as it will be heard in the game.
function voiceTry()
{
	_voiceClear();
	_voiceQueue.push({ text: _voiceText('voteFor', 7), lang: _voiceLang(), afterStart: 0, afterEnd: 0, voice: _voicePicked(), rate: parseFloat($('#form-voice-rate').val()), volume: parseFloat($('#form-voice-volume').val()) });
	_voiceNext();
}

// The voice in the settings of the game - form/game_settings.php: on or off, the voice, the speed, the volume. All
// of it is on this device, the voice for each language of its own. False if the browser can not speak - then the
// settings do not show it.
function voiceSettingsShow()
{
	if (!_voiceSupported())
	{
		return false;
	}
	$('#form-voice-on').attr('checked', _voiceOn);
	// the speed of the list closest to the one kept
	let rate = _voiceRate();
	let best = null;
	$('#form-voice-rate option').each(function()
	{
		if (best == null || Math.abs(parseFloat(this.value) - rate) < Math.abs(parseFloat(best.value) - rate))
		{
			best = this;
		}
	});
	if (best != null)
	{
		$('#form-voice-rate').val(best.value);
	}
	$('#form-voice-volume').val(String(_voiceVolume()));
	_voiceFillVoices();
	window.speechSynthesis.onvoiceschanged = _voiceFillVoices;
	return true;
}

// Ok of the settings.
function voiceSettingsSave()
{
	if (!_voiceSupported() || $('#form-voice-on').length == 0)
	{
		return;
	}
	let wasOn = _voiceOn;
	_voiceOn = $('#form-voice-on').attr('checked') ? true : false;
	localStorage['voice'] = _voiceOn ? '1' : '0';
	let v = _voicePicked();
	if (v != null)
	{
		localStorage['voice-' + _voiceLang()] = v.voiceURI;
	}
	localStorage['voice-rate'] = $('#form-voice-rate').val();
	if ($('#form-voice-volume').length > 0)
	{
		localStorage['voice-volume'] = $('#form-voice-volume').val();
	}
	_voiceClear();
	if (_voiceOn && !wasOn)
	{
		// Said from the touch itself: after that Safari lets the game speak when it wants to.
		_voiceSay('on');
	}
}

// Whom the player nominated this day, or null.
function _voiceNomination(p)
{
	let round = isSet(game.time) ? game.time.round : 0;
	return isSet(p.nominating) && round < p.nominating.length ? p.nominating[round] : null;
}

function _voiceSnapshot()
{
	let players = [];
	for (let p of game.players)
	{
		players.push(
		{
			warnings: isSet(p.warnings) ? p.warnings.length : 0,
			techFouls: isSet(p.techFouls) ? p.techFouls.length : 0,
			death: isSet(p.death) ? p.death.type : null,
			nomination: _voiceNomination(p)
		});
	}
	return { logLength: log.length, time: isSet(game.time) ? structuredClone(game.time) : null, players: players };
}

function _voiceList(nums)
{
	return nums.join(', ');
}

function _voiceIsNight(time)
{
	return time != null && (time.time == 'night start' || time.time == 'shooting' || time.time == 'don' || time.time == 'sheriff' || time.time == 'night end');
}

// "Player number N", or that the speech is short or missed because of three warnings - as the status of the game says, see _uiRender().
// first - the first speech of the day: "player number N, your minute".
function _voiceSpeech(num, first)
{
	let player = game.players[num - 1];
	let r = gameGetRule(/*RULES_3_WARNINGS*/11);
	if (r == /*RULES_3_WARNINGS_NO*/2 ||
		!isSet(player.warnings) ||
		player.warnings.length != 3 ||
		(game.time.round != 0 &&
		gameCompareTimes(player.warnings[2], { time: game.time.time, speaker: game.time.speaker, round: game.time.round - 1 }) < 0))
	{
		_voiceSay(first ? 'speechFirst' : 'speech', num);
	}
	else if (r == /*RULES_3_WARNINGS_SHORT_SPEECH*/1 || gamePlayersCount() <= 4)
	{
		_voiceSay('speechShort', num);
	}
	else
	{
		_voiceSay('speechMissed', num);
	}
}

// Called when the timer button is pressed to start it - see timer.start() in js/src/game-ui.js: what the
// game came to is said now.
//
// The timer starts when the last of these phrases is said: then is called then, and true is returned. False -
// there is nothing to wait for, the timer starts now. Only the first start of the timer at a moment waits: not
// the start after a pause.
function voiceOnTimerStart(then)
{
	let held = _voiceHeld;
	_voiceHeld = [];
	let last = _voiceMomentLast;
	_voiceMomentLast = null;
	if (!_voiceOn)
	{
		return false;
	}
	for (let item of held)
	{
		_voiceQueue.push(item);
	}
	_voiceNext();
	if (last == null || last.done)
	{
		return false;
	}
	last.then = then;
	return true;
}

// The night count: all the numbers from 1 to 10, or only of those at the table - 8.3 of the rules. Or no count at all:
// the mafia shows the number to the referee.
function _voiceCount()
{
	let rule = Number(gameGetRule(/*RULES_SHOOTING*/14)); // a digit of the code - a string
	if (rule == /*RULES_SHOOTING_SHOW*/2)
	{
		_voiceSay('shootingShow');
		return;
	}
	let aliveOnly = rule == /*RULES_SHOOTING_ALIVE_ONLY*/1;
	let nums = [];
	for (let i = 0; i < 10; ++i)
	{
		if (!aliveOnly || !isSet(game.players[i].death))
		{
			nums.push(i + 1);
		}
	}
	if (nums.length == 0)
	{
		return;
	}
	_voiceSay('shootingStart', nums[0]);
	for (let i = 1; i < nums.length; ++i)
	{
		// The first number is at the end of a long phrase: the silence after it is the same as between the
		// numbers - see countGap in _voiceNext(). Then one every VOICE_COUNT_STEP.
		_voiceAdd(_voiceText('shootingNext', nums[i]), i == 1 ? 0 : VOICE_COUNT_STEP, i == 1 ? 0 : 300, true, i == 1);
	}
}

// What the players did between two drawings: warnings, technical fouls, leaving the table.
function _voicePlayers(before)
{
	for (let i = 0; i < 10; ++i)
	{
		let p = game.players[i];
		let b = before.players[i];
		let num = i + 1;

		let w = isSet(p.warnings) ? p.warnings.length : 0;
		if (w > b.warnings)
		{
			switch (w)
			{
			case 1:
				_voiceSay('warning1', num);
				break;
			case 2:
				_voiceSay('warning2', num);
				break;
			case 3:
				_voiceSay('warning3', num);
				switch (Number(gameGetRule(/*RULES_3_WARNINGS*/11))) // a digit of the code - a string, and switch compares strictly
				{
				case /*RULES_3_WARNINGS_LOSE_SPEECH*/0:
					_voiceSay(gamePlayersCount() <= 4 ? 'warning3ShortSpeech' : 'warning3LoseSpeech', num);
					break;
				case /*RULES_3_WARNINGS_SHORT_SPEECH*/1:
					_voiceSay('warning3ShortSpeech', num);
					break;
				}
				break;
			default:
				_voiceSay('warning4', num);
				break;
			}
		}

		let t = isSet(p.techFouls) ? p.techFouls.length : 0;
		if (t > b.techFouls)
		{
			_voiceSay(t >= 2 ? 'techFoul2' : 'techFoul1', num);
		}

		if (isSet(p.death) && b.death == null)
		{
			switch (p.death.type)
			{
			case 'kickOut':
				_voiceSay('kickOut', num);
				break;
			case 'teamKickOut':
				_voiceSay('teamKickOut', num);
				break;
			case 'giveUp':
				_voiceSay('giveUp', num);
				break;
			}
		}
	}
}

// The same moment of the game: order is left out, it is what a warning or a kick-out changes - see _gameIncTimeOrder().
function _voiceSameMoment(prev, now)
{
	if (prev == null || now == null)
	{
		return prev == now;
	}
	return prev.time == now.time && prev.round == now.round && prev.nominee == now.nominee &&
		prev.speaker == now.speaker && prev.votingRound == now.votingRound;
}

// What the game came to.
function _voiceTime(before)
{
	let prev = before.time;
	let now = game.time;
	if (now == null || _voiceSameMoment(prev, now))
	{
		return;
	}

	switch (now.time)
	{
	case 'start':
	case 'night start':
		_voiceSay('nightStart');
		break;

	case 'arrangement': // night 0: the mafia agrees on the shots
		_voiceSay('mafiaWakes');
		break;

	case 'relaxed sitting': // night 0: the mafia falls asleep, 20 seconds for everybody to sit as they like
		_voiceSay('relaxedSitting');
		break;

	case 'shooting':
		_voiceCount();
		break;

	case 'don':
		_voiceSay('don');
		break;

	case 'sheriff':
		_voiceSay('sheriff');
		break;

	case 'night kill speaking':
		_voiceSay('morning');
		_voiceSay('nightKill', now.speaker);
		_voiceSay('lastSpeech', now.speaker);
		break;

	case 'speaking':
		if (_voiceIsNight(prev))
		{
			_voiceSay('morning');
			_voiceSay('noKill');
		}
		else if (prev != null && prev.time == 'relaxed sitting')
		{
			_voiceSay('morning');
		}
		_voiceSpeech(now.speaker, prev == null || prev.time != 'speaking'); // the first of the day: after the night, its last word, or the relaxed posture
		break;

	case 'voting start':
	{
		let noms = gameGetNominees();
		if (noms.length == 1)
		{
			_voiceSay('votingStartOne', noms[0]);
		}
		else if (noms.length > 1)
		{
			_voiceSay('votingStart', _voiceList(noms));
		}
		break;
	}

	case 'voting':
		if (isSet(now.nominee))
		{
			let noms = gameGetNominees();
			let isLast = noms.length > 1 && noms[noms.length - 1] == now.nominee;
			let votes = gameHasFeature('v');
			if (prev != null && prev.time == 'voting' && isSet(prev.nominee) && prev.votingRound == now.votingRound)
			{
				// the votes for the one before, and then the next one
				if (votes)
				{
					_voiceSay('votesGot', prev.nominee, _voiceVotes(gameGetVotesCount(prev.nominee)));
				}
			}
			else if (now.votingRound > 0)
			{
				_voiceSay('revoteStart');
			}

			if (isLast)
			{
				if (votes)
				{
					_voiceSay('votesRestCount', now.nominee, _voiceVotes(gameGetVotesCount(now.nominee)));
				}
				else
				{
					_voiceSay('votesRest', now.nominee);
				}
			}
			else
			{
				_voiceSay('voteFor', now.nominee);
			}
		}
		else if (isSet(now.speaker))
		{
			// The votes are split: those who got the most speak again before the next voting.
			if (!(prev != null && prev.time == 'voting' && isSet(prev.speaker)))
			{
				_voiceSay('split', _voiceList(gameGetNominees()));
			}
			_voiceSay('speech', now.speaker);
		}
		break;

	case 'voting kill all':
		_voiceSay('killAll', _voiceList(gameGetNominees())); // those who were split - the same call as gameNext() makes
		break;

	case 'day kill speaking':
		_voiceSay('lastSpeech', now.speaker);
		break;

	case 'end':
		switch (game.winner)
		{
		case 'civ':
			_voiceSay('winCiv');
			break;
		case 'maf':
			_voiceSay('winMaf');
			break;
		case 'tie':
			_voiceSay('tie');
			break;
		}
		break;
	}
}

// Called every time the game is drawn - see _uiRender().
function voiceOnChange()
{
	if (!isSet(game) || !isSet(game.players))
	{
		return;
	}

	let before = _voiceSnap;
	_voiceSnap = _voiceSnapshot();
	if (before != null && !_voiceSameMoment(before.time, _voiceSnap.time))
	{
		_voiceHeld = []; // the moment it was for is over - or was gone back from - with no timer started
		_voiceMomentLast = null;
	}
	if (before != null && log.length < before.logLength)
	{
		voiceStop(); // back: what the voice was saying is not so any more
		return;
	}
	if (!_voiceOn || before == null)
	{
		return; // off, or the first drawing
	}
	_voiceNominated(before);
	if (log.length <= before.logLength)
	{
		return; // back, or a change that is not a step of the game
	}
	_voicePlayers(before);

	// What the game came to: at once if the timer starts automatically, otherwise when the timer button is pressed.
	_voiceHolding = (_settingsFlags & 2/*GAME_SETTINGS_START_TIMER*/) == 0;
	_voiceMoment = true;
	try
	{
		_voiceTime(before);
	}
	finally
	{
		_voiceHolding = false;
		_voiceMoment = false;
	}
}

// "Accepted N" when the speaker nominates a player. A nomination is not a step of the game - it is not put
// into the log - so it is looked for on its own: the same speech, and whom the speaker nominated is new.
// Taking a nomination back says nothing; nor does putting right somebody else's in the dialog of a player.
function _voiceNominated(before)
{
	let now = game.time;
	if (now == null || now.time != 'speaking' || !_voiceSameMoment(before.time, now))
	{
		return;
	}
	let n = _voiceNomination(game.players[now.speaker - 1]);
	if (n != null && n != before.players[now.speaker - 1].nomination)
	{
		_voiceSay('nominated', n);
	}
}

$(function()
{
	_voiceOn = _voiceSupported() && typeof localStorage == "object" && localStorage['voice'] == '1';
	if (_voiceSupported())
	{
		// Chrome gives the list of the voices a moment after the page is loaded - and the first call wakes it up.
		window.speechSynthesis.getVoices();
	}
	$(window).on('pagehide', _voiceClear);
});
