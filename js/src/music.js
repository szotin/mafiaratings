// The page of the collections of music the game plays at night - user_music.php for the collections of a user,
// music.php for the common ones (see show_music_collections() in include/music.php). What it needs to know is in
// _musicSettings: the size of a piece of a file, the limits, the extensions and the words of the page.
//
// Several files can be chosen at once. They go up one after another, each in pieces of _musicSettings.chunk
// (api/ops/music.php: upload_start, upload_chunk, upload_finish), so that neither the limits of PHP on the server
// nor the size of a song stand in the way. Each file has a line of its own saying how far it has got; a file that
// fails says why on its line, and the others go on. The page is drawn anew when all of them are done.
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

	this.play = function(id)
	{
		let snd = document.getElementById('music-snd');
		if (snd.dataset.track == id && !snd.paused)
		{
			snd.pause();
			return;
		}
		snd.dataset.track = id;
		snd.src = 'api/get/music_track.php?id=' + id;
		snd.play();
	}

	this.upload = function(id)
	{
		if (!_busy)
		{
			$('#music-file-' + id).val('').click();
		}
	}

	this.filesChosen = function(id)
	{
		let files = Array.from(document.getElementById('music-file-' + id).files);
		if (files.length == 0)
		{
			return;
		}
		_busy = true;
		let rows = [];
		let body = $('#music-progress-' + id);
		for (let i = 0; i < files.length; ++i)
		{
			let row = $('<tr class="light"><td></td><td colspan="2"></td><td align="right"></td></tr>');
			row.children().eq(1).text(files[i].name);
			row.children().eq(3).text(_l('waiting'));
			body.append(row);
			rows.push(row);
		}

		let next = function(i)
		{
			if (i >= files.length)
			{
				_busy = false;
				refr();
				return;
			}
			_uploadFile(id, files[i], rows[i], function() { next(i + 1); });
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

	function _uploadFile(id, file, row, then)
	{
		let dot = file.name.lastIndexOf('.');
		let ext = dot >= 0 ? file.name.substring(dot + 1).toLowerCase() : '';
		if (_musicSettings.types.indexOf(ext) < 0)
		{
			_say(row, _l('notAudio'), true);
			then();
			return;
		}
		if (file.size > _musicSettings.maxSize)
		{
			_say(row, _l('tooBig'), true);
			then();
			return;
		}

		let failed = function(message)
		{
			_say(row, message, true);
			then();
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
							then();
						}, failed);
						return;
					}
					_say(row, Math.floor(offset * 100 / file.size) + '%');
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
					});
				};
				sendChunk(0, 0);
			}, failed);
		});
	}
}
