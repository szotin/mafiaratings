// The music the game plays at night, to cover up any noise the mafia make. The collection is picked in the settings
// of the game (form/game_settings.php); its tracks come with the game - the music field of get_current in
// api/ops/game.php - and each is given out by api/get/music_track.php.
//
// The music is the referee's: it plays from the moment they start it until they stop it (musicPause()), the day
// too. The game itself turns it on or off only when it goes from one of three states to another - the night, the
// day, a pause (see _musicState()); musicOnChange(), called every time the game is drawn, sees that:
// - the night comes, or the game comes back to it from a pause: the music starts;
// - the night is over - the end of the night on a stream, the morning, the end of the game: it stops;
// - the game is paused: it starts, to fill the break;
// - the pause is over and it is the day: it stops.
// Nothing else touches it: from one speaker, one phase of the night, to the next it plays or is silent as it was.
// Without the checkbox "turn the music on by itself" in the settings of the game, not even these: the referee alone.
// The next start goes on with the track where it stopped. The voice of the game speaks over it: the music is there
// to cover the mafia, so it is not made quieter for anything.
//
// On a table whose OBS scenes the game switches, the scene of the night is the one without the microphone, and the
// music must never be on while the microphone is. So when the game starts it by itself, it waits until OBS has said
// it is on the scene asked for (sceneWhenReady() in game.php), and when the game stops it, it goes off first and the
// game is saved - which is what moves the scenes on - only once it is quiet (musicHoldsSave()). When the referee
// starts it by hand it plays at once: they have asked for it.
//
// There is no gap between two tracks. The tracks play in turn on two <audio>, each through a GainNode of its own:
// the volume of an <audio> itself can not be changed on an iPad. The next track is taken whole beforehand
// (fetch into a Blob), so that nothing has to come over the network when it is needed, and it starts
// _MUSIC_XFADE seconds before the one playing ends, the two crossing over. No more than two tracks are kept at a
// time. An iPad lets a page play sound only after a touch; the first touch anywhere unlocks both players and the
// AudioContext (_musicUnlock()), so that the music can start later by itself, when nobody is touching anything.

var _MUSIC_XFADE = 1.5; // seconds the two tracks cross over
var _MUSIC_STOP = 0.1; // seconds of fading when the night is over: just enough for the speaker not to click

// The phases of the night - see gameIsNight() in game.js. The end of the night (a stream) is not among them: it is
// when the music must be off already.
var _MUSIC_NIGHT = ['start', 'arrangement', 'relaxed sitting', 'night start', 'shooting', 'don', 'sheriff'];

var _musicTracks = []; // { id, duration }
var _musicOrder = []; // the indexes of _musicTracks still to be played, shuffled
var _musicUrls = {}; // track id -> the object URL of its Blob, or a Promise while it is being taken
var _musicCtx = null;
var _musicPlayers = []; // two of { audio, gain, track (index in _musicTracks or -1) }
var _musicCur = -1; // the index in _musicPlayers of the one playing, or of the one that played last
var _musicOn = false; // whether it should be playing
var _musicState = null; // 'night', 'day' or 'pause' - the state of the game the last time it was drawn; null before
var _musicStarting = 0; // > 0 while the game is about to start the music by itself - see _musicAutoStart()
var _musicStartId = 0; // counts the starts and stops, so that a start that waits knows it is no longer wanted
var _musicUnlocked = false; // whether the page has been touched, so that it may play - see _musicUnlock()
var _musicXfading = false;
var _musicVolume = 1; // until the settings of this device say otherwise
var _musicHistory = []; // the indexes in _musicTracks of the tracks that have played, the last one last - see musicPrev()

// Called when the game has come from the site, with the tracks of the collection picked.
function musicInit(tracks)
{
	_musicTracks = isArray(tracks) ? tracks : [];
	try
	{
		let v = parseFloat(localStorage['musicVolume']);
		if (v > 0 && v <= 1)
		{
			_musicVolume = v;
		}
	}
	catch (e)
	{
	}
	if (_musicTracks.length == 0)
	{
		return;
	}
	for (let i = 0; i < 2; ++i)
	{
		let audio = document.createElement('audio');
		audio.preload = 'auto';
		_musicPlayers.push({ audio: audio, gain: null, track: -1 });
		audio.addEventListener('timeupdate', _musicTimeUpdate);
		audio.addEventListener('ended', _musicEnded);
	}
	// The first track is taken at once, so that the first night is heard without waiting for it.
	_musicFetch(_musicTracks[_musicNextIndex(true)].id);
	document.addEventListener('touchend', _musicUnlock, true);
	document.addEventListener('click', _musicUnlock, true);
	document.addEventListener('keydown', _musicUnlock, true);
	_musicShow();
}

// The volume of a player, slowly or at once. In a browser without Web Audio the <audio> itself is turned.
function _musicSetGain(p, value, seconds)
{
	if (p.gain && _musicCtx)
	{
		let g = p.gain.gain;
		let now = _musicCtx.currentTime;
		g.cancelScheduledValues(now);
		g.setValueAtTime(g.value, now);
		if (seconds > 0)
		{
			g.linearRampToValueAtTime(value, now + seconds);
		}
		else
		{
			g.setValueAtTime(value, now);
		}
	}
	else
	{
		p.audio.volume = Math.max(0, Math.min(1, value));
	}
}

// The first touch: the AudioContext and the two players are let to play from now on.
function _musicUnlock()
{
	document.removeEventListener('touchend', _musicUnlock, true);
	document.removeEventListener('click', _musicUnlock, true);
	document.removeEventListener('keydown', _musicUnlock, true);
	try
	{
		_musicCtx = uiAudioContext(); // the one of the sounds of the timer too - see game-ui.js
		if (_musicCtx)
		{
			for (let p of _musicPlayers)
			{
				let source = _musicCtx.createMediaElementSource(p.audio);
				p.gain = _musicCtx.createGain();
				p.gain.gain.value = 0;
				source.connect(p.gain);
				p.gain.connect(_musicCtx.destination);
			}
			_musicCtx.resume();
		}
	}
	catch (e)
	{
		console.log('Music: no Web Audio - ' + e);
		_musicCtx = null;
		for (let p of _musicPlayers)
		{
			p.gain = null;
		}
	}
	for (let p of _musicPlayers)
	{
		if (p.track < 0)
		{
			// A player is unlocked by being played in a touch: a moment of silence.
			p.audio.src = 'data:audio/wav;base64,UklGRiQAAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YQAAAAA=';
			let r = p.audio.play();
			if (r && r.catch)
			{
				r.catch(function() {});
			}
		}
	}
	// A game opened in the middle of the night: the music could not start until now. After whatever the touch
	// itself does - it may be the very press that ends the night, which takes the start back.
	_musicUnlocked = true;
	if (_musicStarting > 0)
	{
		let id = _musicStarting;
		setTimeout(function() { _musicAutoStart(id); }, 0);
	}
}

// The index in _musicTracks of the track to play next: the tracks are shuffled, none played twice before all have
// been. peek - only to see which it is.
function _musicNextIndex(peek)
{
	if (_musicOrder.length == 0)
	{
		for (let i = 0; i < _musicTracks.length; ++i)
		{
			_musicOrder.push(i);
		}
		for (let i = _musicOrder.length - 1; i > 0; --i)
		{
			let j = Math.floor(Math.random() * (i + 1));
			let t = _musicOrder[i];
			_musicOrder[i] = _musicOrder[j];
			_musicOrder[j] = t;
		}
		// not the one that has just played, when there is a choice - or the one just skipped while it was silent
		let cur = _musicCur >= 0 ? _musicPlayers[_musicCur].track : -1;
		if (cur < 0 && _musicHistory.length > 0)
		{
			cur = _musicHistory[_musicHistory.length - 1];
		}
		if (_musicOrder.length > 1 && _musicOrder[0] == cur)
		{
			_musicOrder.push(_musicOrder.shift());
		}
	}
	return peek ? _musicOrder[0] : _musicOrder.shift();
}

// Takes a track whole, if it is not taken yet. Returns a Promise of its object URL.
function _musicFetch(id)
{
	let u = _musicUrls[id];
	if (isString(u))
	{
		return Promise.resolve(u);
	}
	if (u)
	{
		return u;
	}
	let p = fetch('api/get/music_track.php?id=' + id, { credentials: 'same-origin' }).then(function(r)
	{
		if (!r.ok)
		{
			throw new Error('HTTP ' + r.status);
		}
		return r.blob();
	}).then(function(blob)
	{
		let url = URL.createObjectURL(blob);
		_musicUrls[id] = url;
		return url;
	}).catch(function(e)
	{
		console.log('Music: track ' + id + ' - ' + e);
		delete _musicUrls[id];
		throw e;
	});
	_musicUrls[id] = p;
	return p;
}

// Only the tracks of the two players are kept.
function _musicForget()
{
	let keep = {};
	for (let p of _musicPlayers)
	{
		if (p.track >= 0)
		{
			keep[_musicTracks[p.track].id] = true;
		}
	}
	let next = _musicOrder.length > 0 ? _musicTracks[_musicOrder[0]].id : -1;
	for (let id in _musicUrls)
	{
		if (!keep[id] && id != next && isString(_musicUrls[id]))
		{
			URL.revokeObjectURL(_musicUrls[id]);
			delete _musicUrls[id];
		}
	}
}

// Puts the next track on player i and starts it, rising to the volume in rise seconds. then() when it plays.
function _musicStartNext(i, rise, then)
{
	let index = _musicNextIndex(false);
	let id = _musicTracks[index].id;
	_musicFetch(id).then(function(url)
	{
		if (!_musicOn)
		{
			_musicOrder.unshift(index); // it was not heard: it is the next one still
			return;
		}
		let p = _musicPlayers[i];
		p.track = index;
		p.audio.src = url;
		_musicSetGain(p, 0, 0);
		let r = p.audio.play();
		if (r && r.catch)
		{
			r.catch(function(e) { console.log('Music: ' + e); });
		}
		_musicSetGain(p, _musicLevel(), rise);
		_musicHistory.push(index);
		if (_musicHistory.length > 100)
		{
			_musicHistory.shift();
		}
		_musicForget();
		// the next one is taken beforehand
		_musicFetch(_musicTracks[_musicNextIndex(true)].id).catch(function() {});
		if (then)
		{
			then();
		}
		_musicShow();
	}).catch(function()
	{
		// A track that could not be taken is skipped - unless it is the only one.
		if (_musicOn && _musicTracks.length > 1)
		{
			setTimeout(function() { _musicStartNext(i, rise, then); }, 1000);
		}
	});
}

function _musicPlay()
{
	if (_musicTracks.length == 0 || _musicPlayers.length == 0)
	{
		return;
	}
	if (_musicCtx && _musicCtx.state != 'running')
	{
		_musicCtx.resume();
	}
	_musicOn = true;
	let p = _musicCur >= 0 ? _musicPlayers[_musicCur] : null;
	if (p && p.track >= 0 && !p.audio.ended && p.audio.currentTime > 0)
	{
		// the track of the night before, from where it stopped
		_musicSetGain(p, 0, 0);
		let r = p.audio.play();
		if (r && r.catch)
		{
			r.catch(function(e) { console.log('Music: ' + e); });
		}
		_musicSetGain(p, _musicLevel(), _MUSIC_STOP);
		_musicShow();
		return;
	}
	let i = _musicCur >= 0 ? _musicCur : 0;
	_musicCur = i;
	_musicStartNext(i, _MUSIC_STOP);
	_musicShow();
}

function _musicStop()
{
	if (!_musicOn)
	{
		return;
	}
	_musicOn = false;
	for (let i = 0; i < _musicPlayers.length; ++i)
	{
		let p = _musicPlayers[i];
		if (p.audio.paused)
		{
			continue;
		}
		if (_musicXfading && i != _musicCur)
		{
			// the one fading out in a crossover is done with
			p.audio.pause();
			p.track = -1;
			continue;
		}
		_musicSetGain(p, 0, _MUSIC_STOP);
		setTimeout(function()
		{
			if (!_musicOn)
			{
				p.audio.pause();
			}
		}, _MUSIC_STOP * 1000 + 30);
	}
	_musicXfading = false;
	_musicShow();
}

// The track playing is about to end: the next one starts on the other player, and the two cross over.
function _musicTimeUpdate(e)
{
	if (!_musicOn || _musicXfading || _musicCur < 0)
	{
		return;
	}
	let p = _musicPlayers[_musicCur];
	if (e.target !== p.audio || !isFinite(p.audio.duration) || p.audio.duration - p.audio.currentTime > _MUSIC_XFADE)
	{
		return;
	}
	_musicCrossOver();
}

// The track ended with no crossover - the next one was not there in time: it starts now.
function _musicEnded(e)
{
	if (_musicOn && !_musicXfading && _musicCur >= 0 && e.target === _musicPlayers[_musicCur].audio)
	{
		_musicCrossOver();
	}
}

function _musicCrossOver()
{
	_musicXfading = true;
	let from = _musicCur;
	let to = 1 - from;
	_musicStartNext(to, _MUSIC_XFADE, function()
	{
		let old = _musicPlayers[from];
		_musicSetGain(old, 0, _MUSIC_XFADE);
		_musicCur = to;
		setTimeout(function()
		{
			if (_musicCur == to)
			{
				old.audio.pause();
				old.track = -1;
				_musicForget();
			}
			_musicXfading = false;
		}, _MUSIC_XFADE * 1000 + 100);
	});
}

// The state of the game as far as the music is concerned: 'pause' while it is paused, else 'night' or 'day' (the end
// of the game is a day too). null before there is a game.
function _musicGameState()
{
	if (!isSet(game) || game == null || !isSet(game.time) || game.time == null)
	{
		return null;
	}
	if (gameIsPaused())
	{
		return 'pause';
	}
	return _MUSIC_NIGHT.indexOf(game.time.time) >= 0 ? 'night' : 'day';
}

// The game starts the music by itself: the night or a pause has come. On a table whose OBS scenes the game switches,
// only once OBS is on the scene asked for (sceneWhenReady() in game.php). Before the first touch of the page it can
// not start at all; _musicUnlock() comes back here when there is one. It is taken back if the state changes
// meanwhile, or the referee presses the button. id - 0 for a new start, or the one that is waiting.
function _musicAutoStart(id)
{
	if (id == 0)
	{
		_musicStarting = ++_musicStartId;
	}
	else if (id != _musicStarting)
	{
		return;
	}
	if (_musicOn || _musicTracks.length == 0)
	{
		_musicStarting = 0;
		return;
	}
	if (!_musicUnlocked)
	{
		return;
	}
	let me = _musicStarting;
	let state = _musicGameState();
	let stillWanted = function() { return _musicStarting == me && _musicGameState() == state; };
	let start = function()
	{
		_musicStarting = 0;
		if (!_musicOn)
		{
			_musicPlay();
		}
	};
	if (gameIsStreaming() && typeof sceneWhenReady == 'function')
	{
		sceneWhenReady(stillWanted, function(ready)
		{
			if (ready && stillWanted())
			{
				start();
			}
		});
		return;
	}
	start();
}

// Called every time the game is drawn - see _uiRender(). The game turns the music on or off only when it goes from
// the night, the day or a pause to another of them; see the top of the file.
// Nothing of it where the referee has said in the settings that the music is theirs alone
// (GAME_SETTINGS_MUSIC_BY_HAND in include/constants.php).
function musicOnChange()
{
	let state = _musicGameState();
	if ((_settingsFlags & 64/*GAME_SETTINGS_MUSIC_BY_HAND*/) != 0)
	{
		state = null;
	}
	if (state != null && state != _musicState)
	{
		let was = _musicState;
		_musicState = state;
		if (state != 'day')
		{
			_musicAutoStart(0); // the night, a pause - or a game opened in one of them
		}
		else if (was != null)
		{
			_musicStarting = 0;
			_musicStop();
		}
	}
	_musicShow();
}

// Whether the game is to wait with saving itself (gameSave() in game.js): the night or a pause is over and the music
// is still fading. What the game saves is what moves the OBS scenes on, and the music must be off before the scene
// of the day - the one with the microphone - comes up. It is a tenth of a second, and the game is saved every second.
function musicHoldsSave()
{
	if (_musicOn)
	{
		return false;
	}
	for (let p of _musicPlayers)
	{
		if (p.track >= 0 && !p.audio.paused)
		{
			return true;
		}
	}
	return false;
}

// The track that is playing, or that the next night goes on with: index in _musicTracks, -1 where none is known.
function _musicNowIndex()
{
	if (_musicCur >= 0 && _musicPlayers[_musicCur].track >= 0)
	{
		return _musicPlayers[_musicCur].track;
	}
	return _musicOrder.length > 0 ? _musicOrder[0] : -1;
}

var _musicShown = null; // what _musicShow() drew last, so that it is not drawn again every time the game is

// The buttons beside Pause (#music-box in game.php): the track, which opens the list to pick another from, the one
// before, pause or play, the next one - and after them the volume of the whole game (uiVolume() in game-ui.js), which
// is there without any music too. There all through the game, so that the next night can be given its song in the day.
// The middle one tells what the music is doing: playing - the pause; silent - the play.
function _musicShow()
{
	let box = $('#music-box');
	// The slider is made once and never drawn again: the song changes by itself at the end of a track, and a slider
	// drawn anew would slip from under the finger dragging it.
	let vol = box.find('.vol-all');
	if (vol.length == 0)
	{
		box.html('<input type="range" class="vol-all" min="0.05" max="1" step="0.05">');
		vol = box.find('.vol-all');
		vol.val(String(uiVolume()));
		_musicVolTitle(vol);
		vol.on('input', function()
		{
			uiSetVolume(parseFloat(this.value));
			_musicVolTitle(vol);
		}).on('change', function()
		{
			this.blur(); // so that the keys of the game are the game's again, not the slider's
		});
	}

	let html = '';
	let name = '';
	if (_musicTracks.length > 0)
	{
		let now = _musicNowIndex();
		name = now >= 0 ? _musicTracks[now].name : '';
		let pause = _musicOn ?
			'title="' + l('PauseMusic') + '">&#10074;&#10074;' :
			'title="' + l('ResumeMusic') + '">&#9654;';
		html = '<button class="scene-btn music-btn" onclick="musicChoose()" title="' + l('Music') + '"></button>' +
			'<button class="scene-btn music-skip" onclick="musicPrev()" title="' + l('PrevTrack') + '">&#9664;&#9664;</button>' +
			'<button class="scene-btn music-pause" onclick="musicPause()" ' + pause + '</button>' +
			'<button class="scene-btn music-skip" onclick="musicNext()" title="' + l('NextTrack') + '">&#9654;&#9654;</button>';
	}
	if (_musicShown === html + name)
	{
		return;
	}
	_musicShown = html + name;
	box.find('button').remove();
	box.prepend(html);
	box.find('.music-btn').text('\u266A ' + name);
}

function _musicVolTitle(vol)
{
	vol.attr('title', l('VolumeAll') + ': ' + Math.round(uiVolume() * 100) + '%');
}

// How loud the music is heard: its volume in the settings times that of the whole game.
function _musicLevel()
{
	return _musicVolume * uiVolume();
}

// The volume of the whole game has changed (uiSetVolume()): the track playing goes to it in seconds - in a crossover
// the one coming in, which gets there sooner than it would have; the one going out goes on fading.
function musicLevelChanged(seconds)
{
	if (_musicOn && _musicCur >= 0 && _musicPlayers[_musicCur].track >= 0)
	{
		_musicSetGain(_musicPlayers[_musicCur], _musicLevel(), seconds);
	}
}

// The middle button: the referee stops the music, or starts it - at once, where it stopped: on a table with OBS it
// does not wait for any scene, they have asked for it. Either way it stays so until they press it again, or the game
// goes from the day to the night or the other way, or is paused or goes on (see the top of the file). A start the
// game was about to make by itself is taken back.
function musicPause()
{
	_musicStarting = 0;
	if (_musicOn)
	{
		_musicStop();
	}
	else
	{
		_musicPlay(); // the press itself is the touch a tablet waits for - see _musicUnlock()
	}
	_musicShow();
}

// The song before, now - the way musicNext() brings in any other one. The one it goes back from is the next one
// after it again. With nothing before it, the song playing starts from its beginning.
function musicPrev()
{
	if (_musicTracks.length == 0)
	{
		return;
	}
	if (_musicXfading)
	{
		// The two are crossing over: it goes back when they are done, as musicNext() goes on.
		setTimeout(musicPrev, _MUSIC_XFADE * 1000 + 150);
		return;
	}
	let p = _musicCur >= 0 ? _musicPlayers[_musicCur] : null;
	let onPlayer = p != null && p.track >= 0; // the song is playing, or stopped to go on at the next start
	if (_musicOn && !onPlayer)
	{
		return; // the first track is still being taken
	}
	let h = _musicHistory.length;
	let back = onPlayer && h > 0 && _musicHistory[h - 1] == p.track ? 2 : 1;
	if (h < back)
	{
		if (onPlayer)
		{
			p.audio.currentTime = 0;
		}
		return;
	}
	let prev = _musicHistory[h - back];
	_musicHistory.length = h - back;
	if (onPlayer)
	{
		_musicOrder.unshift(p.track);
	}
	musicNext(prev);
}

// Another song, now: the one picked - index in _musicTracks - or the next of the shuffled ones. It comes in the
// way the next track always does, the two crossing over. While the music is off it is the song the next start
// begins with, and the track that stopped is let go.
function musicNext(index)
{
	if (_musicTracks.length == 0)
	{
		return;
	}
	if (isSet(index))
	{
		let k = _musicOrder.indexOf(index);
		if (k >= 0)
		{
			_musicOrder.splice(k, 1);
		}
		_musicOrder.unshift(index);
	}
	else if (_musicOrder.length == 0)
	{
		_musicNextIndex(true); // shuffled again
	}

	if (_musicOn)
	{
		let p = _musicCur >= 0 ? _musicPlayers[_musicCur] : null;
		if (_musicXfading)
		{
			// The two are crossing over already: the one asked for comes in when they are done.
			setTimeout(function() { musicNext(); }, _MUSIC_XFADE * 1000 + 150);
		}
		else if (p && p.track >= 0)
		{
			_musicCrossOver();
		}
		// else the first track of the night is still being taken; the one asked for is next after it
	}
	else
	{
		let p = _musicCur >= 0 ? _musicPlayers[_musicCur] : null;
		if (p && p.track >= 0)
		{
			// the song that stopped is let go: the one shown now is the first of the order
			p.audio.pause();
			p.track = -1;
		}
		else if (!isSet(index))
		{
			// Nothing on the player: the song shown is the one the next start begins with, and it is skipped -
			// into the history, so that musicPrev() brings it back. Without this, a second press in the day, or
			// any before the first night, did nothing.
			_musicHistory.push(_musicOrder.shift());
			if (_musicHistory.length > 100)
			{
				_musicHistory.shift();
			}
			_musicNextIndex(true); // shuffled again when that was the last
		}
		_musicFetch(_musicTracks[_musicOrder[0]].id).catch(function() {});
		_musicForget();
	}
	_musicShow();
}

// The list of the songs of the collection, to pick the one to play now.
function musicChoose()
{
	if (_musicTracks.length == 0)
	{
		return;
	}
	let now = _musicNowIndex();
	let html = '<div class="music-list">';
	for (let i = 0; i < _musicTracks.length; ++i)
	{
		html += '<button class="music-item' + (i == now ? ' current' : '') + '" data-index="' + i + '"></button>';
	}
	html += '</div>';
	let box = dlg.custom(html, l('Music'), 420, {}, undefined, 'form');
	box.find('.music-item').each(function()
	{
		let i = parseInt($(this).attr('data-index'));
		$(this).text(_musicTracks[i].name + (i == now ? ' - ' + l('MusicNow') : ''));
	}).click(function()
	{
		let i = parseInt($(this).attr('data-index'));
		box.dialog('close');
		if (i != _musicNowIndex() || !_musicOn)
		{
			musicNext(i);
		}
	});
}

// The settings dialog (form/game_settings.php): how loud it is, kept on this device.
function musicSettingsShow()
{
	$('#form-music-volume').val(String(_musicVolume));
	return true;
}

// The slider of the settings is being moved: the music playing is heard at v (times the volume of the whole game) at
// once. With no v, it goes back to the volume kept - the dialog is closed.
function musicVolumeTry(v)
{
	if (!isSet(v) || !(v > 0 && v <= 1))
	{
		v = _musicVolume;
	}
	if (_musicOn && _musicCur >= 0 && !_musicXfading)
	{
		_musicSetGain(_musicPlayers[_musicCur], v * uiVolume(), 0.1);
	}
}

// Ok of the settings: the volume from now on, kept on this device.
function musicSettingsSave()
{
	let v = parseFloat($('#form-music-volume').val());
	if (!(v > 0 && v <= 1))
	{
		return;
	}
	_musicVolume = v;
	try
	{
		localStorage['musicVolume'] = String(v);
	}
	catch (e)
	{
	}
	musicLevelChanged(0.2);
}
