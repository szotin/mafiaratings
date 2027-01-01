// The page of the collections of music the game plays at night - account_game.php (the tab Game of the settings) for the collections of a user,
// music.php for the common ones (see show_music_collections() in include/music.php). What it needs to know is in
// _musicSettings: the size of a piece of a file, the limits, the extensions and the words of the page.
//
// Several files can be chosen at once. They go up one after another, each in pieces of _musicSettings.chunk
// (api/ops/music.php: upload_start, upload_chunk, upload_finish), so that neither the limits of PHP on the server
// nor the size of a song stand in the way. Each file has a line of its own saying how far it has got; a file that
// fails says why on its line, and the others go on. The page is drawn anew when all of them are done. A panel at the
// bottom of the screen says which file is going up and how far all of them have got - on a phone the lines are below
// the screen - and the screen is kept on meanwhile.
var music = new function()
{
	let _busy = false;

	function _l(key)
	{
		return _musicSettings.l[key];
	}

	// A dialog asking for a name. onOk(name) when it is not empty.
	function _askName(title, value, onOk)
	{
		let html = '<input id="music-name-input" class="longest" value="' + (value ? value.replace(/&/g, '&amp;').replace(/"/g, '&quot;') : '') + '">';
		dlg.okCancel(html, title, 400, function()
		{
			let name = $('#music-name-input').val().trim();
			if (name.length > 0)
			{
				onOk(name);
			}
		});
		$('#music-name-input').focus().select();
	}

	this.createCollection = function(userId)
	{
		_askName(_l('collectionName'), '', function(name)
		{
			let params = { op: 'create_collection', name: name };
			if (userId)
			{
				params.user_id = userId;
			}
			json.post('api/ops/music.php', params, refr);
		});
	}

	this.renameCollection = function(id)
	{
		_askName(_l('collectionName'), $('#music-name-' + id).text(), function(name)
		{
			json.post('api/ops/music.php', { op: 'change_collection', collection_id: id, name: name }, refr);
		});
	}

	this.deleteCollection = function(id)
	{
		dlg.yesNo(_l('deleteCollection'), null, null, function()
		{
			json.post('api/ops/music.php', { op: 'delete_collection', collection_id: id }, refr);
		});
	}

	this.renameTrack = function(id)
	{
		_askName(_l('trackName'), $('#music-track-' + id).text(), function(name)
		{
			json.post('api/ops/music.php', { op: 'change_track', track_id: id, name: name }, refr);
		});
	}

	this.deleteTrack = function(id)
	{
		dlg.yesNo(_l('deleteTrack'), null, null, function()
		{
			json.post('api/ops/music.php', { op: 'delete_track', track_id: id }, refr);
		});
	}

	// The button of the track that is playing is its stop button, and the rest are play buttons. id - the track
	// playing, or null for none.
	function _showPlaying(id)
	{
		$('button[id^="music-play-"]').html(_musicSettings.icons.play).attr('title', _l('listen'));
		if (id)
		{
			$('#music-play-' + id).html(_musicSettings.icons.pause).attr('title', _l('stop'));
		}
	}

	let _hooked = false;

	this.play = function(id)
	{
		let snd = document.getElementById('music-snd');
		if (!_hooked)
		{
			_hooked = true;
			snd.addEventListener('playing', function() { _showPlaying(snd.dataset.track); });
			snd.addEventListener('pause', function() { _showPlaying(null); });
			snd.addEventListener('ended', function() { _showPlaying(null); });
			snd.addEventListener('error', function() { _showPlaying(null); });
		}
		if (snd.dataset.track == id && !snd.paused)
		{
			snd.pause();
			return;
		}
		snd.dataset.track = id;
		snd.src = 'api/get/music_track.php?id=' + id;
		_showPlaying(id); // at once: a song can take a moment to start
		let r = snd.play();
		if (r && r.catch)
		{
			r.catch(function() { _showPlaying(null); });
		}
	}

	this.upload = function(id)
	{
		if (!_busy)
		{
			$('#music-file-' + id).val('').click();
		}
	}

	// The panel at the bottom of the screen saying how far the upload has got: on a phone the lines of the files are
	// below the screen. The bar counts the bytes of all the files chosen; a file that failed counts as done.
	let _panel = null;
	let _total = 0; // bytes
	let _done = 0; // bytes of the files done with
	let _failed = 0;
	let _wakeLock = null;

	function _showPanel(index, count, name, bytes)
	{
		if (_panel == null)
		{
			_panel = $('<div class="music-upload"><div class="music-upload-what"></div><div class="music-upload-name"></div>' +
				'<div class="music-upload-bar"><div></div></div><div class="music-upload-failed error"></div></div>');
			$('body').append(_panel).addClass('music-uploading');
		}
		let percent = _total > 0 ? Math.min(100, Math.floor((_done + bytes) * 100 / _total)) : 0;
		_panel.find('.music-upload-what').text(_l('uploading').replace('[0]', index + 1).replace('[1]', count) + ' - ' + percent + '%');
		_panel.find('.music-upload-name').text(name);
		_panel.find('.music-upload-bar > div').css('width', percent + '%');
		_panel.find('.music-upload-failed').text(_failed > 0 ? _l('failed').replace('[0]', _failed) : '');
	}

	function _leaving(e)
	{
		e.preventDefault();
		e.returnValue = '';
		return '';
	}

	this.filesChosen = function(id)
	{
		let files = Array.from(document.getElementById('music-file-' + id).files);
		if (files.length == 0)
		{
			return;
		}
		_busy = true;
		_total = 0;
		_done = 0;
		_failed = 0;
		let rows = [];
		let body = $('#music-progress-' + id);
		for (let i = 0; i < files.length; ++i)
		{
			let row = $('<tr class="light"><td></td><td colspan="2"></td><td align="right"></td></tr>');
			row.children().eq(1).text(files[i].name);
			row.children().eq(3).text(_l('waiting'));
			body.append(row);
			rows.push(row);
			_total += files[i].size;
		}

		// Leaving the page would stop it, and so would the screen going dark on a phone.
		window.addEventListener('beforeunload', _leaving);
		if (navigator.wakeLock)
		{
			navigator.wakeLock.request('screen').then(function(lock) { _wakeLock = lock; }).catch(function() {});
		}

		let next = function(i)
		{
			if (i >= files.length)
			{
				_busy = false;
				window.removeEventListener('beforeunload', _leaving);
				if (_wakeLock)
				{
					_wakeLock.release();
					_wakeLock = null;
				}
				refr();
				return;
			}
			let progress = function(bytes) { _showPanel(i, files.length, files[i].name, bytes); };
			progress(0);
			_uploadFile(id, files[i], rows[i], progress, function(ok)
			{
				_done += files[i].size;
				if (!ok)
				{
					++_failed;
				}
				next(i + 1);
			});
		};
		next(0);
	}

	function _say(row, text, isError)
	{
		let cell = row.children().eq(3);
		cell.text(text);
		if (isError)
		{
			row.children().eq(1).append($('<div class="error"></div>').text(text));
			cell.text('');
		}
	}

	// How long the file plays, as the browser finds it: 0 when it can not play it.
	function _duration(file, then)
	{
		let audio = document.createElement('audio');
		let url = URL.createObjectURL(file);
		let done = false;
		let finish = function(seconds)
		{
			if (!done)
			{
				done = true;
				URL.revokeObjectURL(url);
				then(seconds);
			}
		};
		audio.preload = 'metadata';
		audio.onloadedmetadata = function() { finish(isFinite(audio.duration) ? Math.round(audio.duration) : 0); };
		audio.onerror = function() { finish(0); };
		setTimeout(function() { finish(0); }, 10000);
		audio.src = url;
	}

	// progress(bytes) - how much of the file has gone up; then(ok) when it is done with.
	function _uploadFile(id, file, row, progress, then)
	{
		let dot = file.name.lastIndexOf('.');
		let ext = dot >= 0 ? file.name.substring(dot + 1).toLowerCase() : '';
		if (_musicSettings.types.indexOf(ext) < 0)
		{
			_say(row, _l('notAudio'), true);
			then(false);
			return;
		}
		if (file.size > _musicSettings.maxSize)
		{
			_say(row, _l('tooBig'), true);
			then(false);
			return;
		}

		let failed = function(message)
		{
			_say(row, message, true);
			then(false);
			return true; // said on its line - no dialog over the page
		};

		_duration(file, function(duration)
		{
			json.post('api/ops/music.php', { op: 'upload_start', collection_id: id, name: file.name, size: file.size }, function(data)
			{
				let token = data.token;
				let sendChunk = function(offset, attempt)
				{
					if (offset >= file.size)
					{
						json.post('api/ops/music.php', { op: 'upload_finish', token: token, duration: duration }, function()
						{
							_say(row, duration > 0 ? _l('done') : _l('cantPlay'), duration <= 0);
							then(true);
						}, failed);
						return;
					}
					_say(row, Math.floor(offset * 100 / file.size) + '%');
					progress(offset);
					let chunk = file.slice(offset, Math.min(file.size, offset + _musicSettings.chunk));
					json.upload('api/ops/music.php', { op: 'upload_chunk', token: token, offset: offset, chunk: chunk }, 0, function(r)
					{
						sendChunk(r.received, 0);
					},
					function(message)
					{
						// A piece is sent again a couple of times before the file is given up on: a network that
						// blinks should not cost the whole song.
						if (attempt < 2)
						{
							setTimeout(function() { sendChunk(offset, attempt + 1); }, 1000);
							return true;
						}
						return failed(message);
					},
					function(e)
					{
						// how much of the piece has gone - on a slow phone network a piece takes a while
						if (e.lengthComputable && e.total > 0)
						{
							progress(offset + Math.min(chunk.size, chunk.size * e.loaded / e.total));
						}
					});
				};
				sendChunk(0, 0);
			}, failed);
		});
	}
}
