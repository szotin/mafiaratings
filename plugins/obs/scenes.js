//  Changes the OBS scene from inside a browser source, without obs-websocket.
//
//  A page shown as a browser source gets window.obsstudio from OBS itself, and that object can
//  change the scene. So the pages already standing in the scene collection - the glyphs, the
//  info bar, the between-games screens - can do the switching between them, and there is
//  nothing to install, no server to enable, no port and no password. The source has to be set
//  to Page permissions: Advanced, which is the control level the switching needs.
//
//  The page is told what to switch to by the site: api/get/stream.php says what the game being
//  played is asking for and what, if anything, a person has asked for by hand. Several sources
//  may be running at once and all of them do this; they all read the same answer and ask for
//  the same scene, and asking OBS for the scene it is already showing does nothing, so they do
//  not need to know about each other.
//
//  Outside OBS - in an ordinary browser - window.obsstudio is not there and this does nothing
//  at all, which is what a page opened for a look should do.

var obsScenes = new function()
{
	var settingsUrl;   // where to ask what scene this table should be showing
	var params;        // which table that is
	var interval;      // how long between one asking and the next
	// Turns of the clock the site is not asked on, while it is turning requests away: each
	// failure doubles the number skipped, up to about half a minute, and the first answer
	// brings the asking straight back - see nextDelay() in obs.js, which keeps the same rule.
	var holdOff = 0;
	var holdLen = 0;
	var lastAuto;      // the last scene the game asked for, carried out or not
	var lastManual;    // when the last order from a person was given, or null before the
	                   // first answer has been read - see poll()

	// The scene the table should be on, and whether OBS has been seen on it. Asking is one
	// thing and OBS carrying it out is another - see press(), which is where they are told
	// apart.
	var wanted;        // the scene last decided on, or null where none has been
	var wantedAt;      // when it was decided, so that it is not asked for for ever
	var settled;       // whether OBS has been on it since it was decided
	var current;       // the scene OBS says it is on, or null where it has not said

	// What was last told to the settings page, so that it has the scenes of this OBS to offer
	// and can say when a source is not allowed to switch. Asked again every time round: a
	// scene can be added, renamed or taken away while the source is running, and OBS does not
	// reload the page when that happens.
	var reportedScenes = null;
	var reportedLevel = null;

	// What OBS has said about its stream, as stretches of one state: [{from, to, up}] in this
	// machine's milliseconds. Kept here rather than sent and forgotten, because the times we
	// most need to account for are exactly the times we cannot send anything - and because the
	// site clips what it is given to the part it has no account of yet, so sending the same
	// stretch twice costs nothing and changes nothing.
	var runs = [];
	var RUN_LIMIT = 50;        // a stream that flapped more than this has said all it can
	var RUN_MEMORY = 3600000;  // an hour; the site will long since have accounted for the rest

	// When OBS went on the air, as this machine's milliseconds, and only when we watched it
	// happen. The recording begins with the first picture OBS sends, so this is the one moment
	// that ties our clock to the recording - and the site works out the delay of the stream
	// from it. A stream that was already running when this page opened tells us nothing about
	// when it began, so nothing is claimed there.
	var startedAt = null;
	var DOWN_EVIDENCE = 30000; // how long we must have watched it being off before we believe

	// Whether OBS was streaming when it last said, or null before it has said anything. The
	// runs above are the account of what happened and are read long afterwards; this is the
	// one state the site shows while the tournament is on.
	var liveNow = null;

	this.start = function(url, tableParams, delay)
	{
		if (!window.obsstudio)
		{
			return; // not inside OBS: nothing here to switch
		}

		settingsUrl = url;
		params = tableParams;
		interval = delay;
		lastAuto = null;
		lastManual = null;
		wanted = null;
		wantedAt = 0;
		settled = false;
		current = null;
		liveNow = null;

		report();
		sampleStream();
		sampleScene();
		poll();
		setInterval(function()
		{
			report();
			sampleStream();
			sampleScene();
			if (holdOff > 0)
			{
				holdOff -= 1;
			}
			else
			{
				poll();
			}
			press();
		}, interval);

		// OBS says so itself the moment it happens, which is closer than the next time round -
		// and it is proof that the stream has only just begun, which polling alone never is.
		window.addEventListener('obsStreamingStarted', function() { startedAt = Date.now(); note(true); });
		window.addEventListener('obsStreamingStopped', function() { note(false); });

		// And it says so when the scene changes, however it was changed - by us, by somebody at
		// the machine, by anything else. That is how an order is seen to have been carried out,
		// and how one that came to nothing is seen to have come to nothing.
		window.addEventListener('obsSceneChanged', function(event)
		{
			if (event && event.detail && typeof event.detail.name === 'string')
			{
				onScene(event.detail.name);
			}
		});
	}

	// Whether OBS is streaming at this moment. Asked every time round rather than relied upon
	// from the events alone, because this page may have been opened in the middle of a stream
	// and have missed the event that started it.
	//
	// The answer is noted whenever it arrives and is never waited for: a getStatus that does
	// not call back must not be allowed to stop the asking, since silence towards the site is
	// itself read as the machine being off the air.
	function sampleStream()
	{
		if (!window.obsstudio.getStatus)
		{
			return; // an OBS too old to say; the site falls back to reading our silence
		}
		window.obsstudio.getStatus(function(status)
		{
			if (status && typeof status.streaming === 'boolean')
			{
				note(status.streaming);
			}
		});
	}

	// Adds this moment to the account. It joins the stretch before it when that stretch says
	// the same thing and ran up to a moment ago; a longer break than that is a break in what
	// we know, not something to paper over.
	function note(up)
	{
		liveNow = up;
		var now = Date.now();
		var last = runs.length > 0 ? runs[runs.length - 1] : null;
		if (last && last.up === up && now - last.to <= interval * 3)
		{
			last.to = now;
		}
		else
		{
			// Going on the air while we were watching it be off, for long enough that we know
			// it really was off rather than that we had only just arrived. That is a start we
			// can put a time to - see startedAt.
			if (up && last && !last.up && now - last.to <= interval * 3 && last.to - last.from >= DOWN_EVIDENCE)
			{
				startedAt = now;
			}
			runs.push({ from: now, to: now, up: up });
		}

		while (runs.length > RUN_LIMIT || (runs.length > 1 && now - runs[0].to > RUN_MEMORY))
		{
			runs.shift();
		}
	}

	// The account as ages in seconds, so that it is read against the site's clock rather than
	// this machine's. A hall laptop with the wrong date would otherwise place every break in
	// the wrong century.
	function account()
	{
		var now = Date.now();
		var parts = [];
		for (var i = 0; i < runs.length; ++i)
		{
			var r = runs[i];
			parts.push(Math.round((now - r.from) / 1000) + '-' + Math.round((now - r.to) / 1000) +
				':' + (r.up ? 1 : 0));
		}
		return parts.join(',');
	}

	function poll()
	{
		// obs=1 says this is asked from inside OBS, and seen carries what OBS has been saying
		// about its stream since we last got through. Between them they tell the site what the
		// machine was doing while it was not answering, which is what settles where a game
		// sits in the recording afterwards. A silence we never explain is not taken for a
		// break - see include/broadcast.php - so the account is worth re-sending for as long
		// as we have it.
		//
		// started carries the moment OBS went on the air, where we saw it happen. It is sent
		// again and again until it ages out, because the site can only use it once it knows
		// what YouTube says about the same broadcast, and that may be a couple of minutes off.
		var query = settingsUrl + '&obs=1&seen=' + encodeURIComponent(account());
		if (startedAt !== null)
		{
			var age = Math.round((Date.now() - startedAt) / 1000);
			if (age * 1000 > RUN_MEMORY)
			{
				startedAt = null;
			}
			else
			{
				query += '&started=' + age;
			}
		}

		// What this OBS is doing at this moment: the scene it is on, and whether it is on the
		// air. Both are already asked of OBS every time round for our own purposes - the scene
		// to know whether an order of ours was carried out, the stream to keep the account
		// above - so saying them costs nothing but the few characters they take.
		//
		// They ride along with the heartbeat rather than going in the report() below, which is
		// sent only when it changes. How old this is matters: the settings page shows it as
		// what is happening now, and it may say so only for as long as we are still here. The
		// heartbeat is what says we are, so this travels with it and is as fresh as it is.
		if (current !== null)
		{
			query += '&now=' + encodeURIComponent(current);
		}
		if (liveNow !== null)
		{
			query += '&live=' + (liveNow ? '1' : '0');
		}

		fetch(query + '&' + new URLSearchParams(params)).
			then(function(response) { return response.ok ? response.json() : Promise.reject(response.status); }).
			then(function(answer)
			{
				holdLen = 0;
				if (answer && answer.stream && answer.stream.scene)
				{
					follow(answer.stream.scene);
				}
			}).
			// The site is not answering: the scene is left alone, and the next few turns are let
			// go by before it is asked again.
			catch(function(error) { holdLen = Math.min(holdLen > 0 ? holdLen * 2 : 1, 15); holdOff = holdLen; });
	}

	// An order from a person is carried out once, when it is newer than the last one we saw,
	// and then it stands: the automatic scene is followed again only when the game moves it on
	// by itself. That is what lets somebody switch by hand in the middle of a phase without the
	// next second putting it straight back.
	function follow(scene)
	{
		// The table has been taken off OBS altogether - see the switch on the stream settings
		// page. Nothing is asked of the program we are running in from here on: whatever we were
		// in the middle of asking for is dropped, and what is on the screen is whatever the
		// person at the keyboard put there. The site empties the scenes as well, so a source
		// still running a script from before this existed is quietened the same way - this is
		// only what makes it happen at once rather than within the next few seconds.
		if (scene.obs === 0)
		{
			lastManual = scene.manualTime;
			lastAuto = scene.auto;
			want('');
			return;
		}

		// The first answer is read and not acted on. An order by hand is something somebody did
		// at a moment, not a state the table is in, and a source that has only just opened was
		// not there when it was given: carrying it out now would be answering for a person who
		// has long since walked away.
		//
		// That is what happened to a table at MafClub LA on the 18th of November 2026. An order
		// to show the scene called Day was given early in the evening; from then on every source
		// that opened - a source added to OBS, an OBS restarted, a second machine, this page
		// loading itself again after a deploy - read it as news and dragged the scene back onto
		// Day. Nobody could hold a scene for more than a second, and the order could not be
		// taken back either, because the buttons that give one are drawn only from the list of
		// scenes the site has, and that list had been emptied by then.
		if (lastManual === null)
		{
			lastManual = scene.manualTime;
		}
		else if (scene.manualTime > lastManual)
		{
			lastManual = scene.manualTime;
			lastAuto = scene.auto;
			want(scene.manual);
			return;
		}

		if (scene.auto != lastAuto)
		{
			lastAuto = scene.auto;
			want(scene.auto);
		}
	}

	// Which scene OBS is on. It is asked for every time round as well as listened for: an event
	// that never arrives - a source still loading when it was sent, an OBS that does not send it
	// at all - would otherwise leave us certain of something that was never so.
	function sampleScene()
	{
		if (!window.obsstudio.getCurrentScene)
		{
			return; // an OBS too old to say; see press()
		}
		window.obsstudio.getCurrentScene(function(scene)
		{
			if (scene && typeof scene.name === 'string')
			{
				onScene(scene.name);
			}
		});
	}

	function onScene(name)
	{
		current = name;
		if (wanted !== null && name === wanted)
		{
			settled = true;
		}
	}

	// The scene the table is to be put on from here. Nothing is taken as done by saying it.
	function want(name)
	{
		if (!name)
		{
			wanted = null; // the table has not been given a scene for this; leave it alone
			return;
		}
		wanted = name;
		wantedAt = Date.now();
		settled = false;
		press();
	}

	// How long a scene goes on being asked for before it is let be. An order that is carried out
	// is seen to have been within a moment, because OBS says so itself, so this is only ever
	// reached by one that cannot be carried out at all - a scene renamed or taken away, or a
	// source that is not allowed to switch.
	var PRESS_LIMIT = 15000;

	// Asks OBS for the scene the table should be on, and goes on asking until OBS is on it.
	//
	// It used to be asked once and written down as done. But the asking can come to nothing: a
	// source that is still starting up may not be allowed to switch yet, and then the call is
	// simply dropped. From that moment the source was certain the scene was up when it was not,
	// and would never ask for that scene again - it only ever asked for a scene that differed
	// from the last one it had asked for. That is what left the first game of a tournament
	// playing under the break scene: the game scene had been asked for while the source was
	// starting, the asking went nowhere, and when the game began there was nothing to tell that
	// scene apart from one already showing. Every phase after it asked for a different scene and
	// so came up as it should, which is why only the first switch of all went wrong.
	//
	// A scene that OBS reaches by any other means - somebody switching by hand at the machine -
	// settles this just the same, so a hand switch is still not fought over: by the time anybody
	// can make one, the scene we asked for has long since been seen.
	//
	// An OBS too old to say which scene it is on cannot be checked at all, and there the single
	// ask stands as it always did.
	function press()
	{
		if (wanted === null || settled || !window.obsstudio.setCurrentScene)
		{
			return;
		}

		if (!window.obsstudio.getCurrentScene)
		{
			settled = true; // nothing here can tell whether it worked, so it is asked once
			window.obsstudio.setCurrentScene(wanted);
			return;
		}

		if (current === wanted)
		{
			settled = true; // already there; asking again would be asking for nothing
			return;
		}

		if (Date.now() - wantedAt > PRESS_LIMIT)
		{
			return; // it cannot be done, so leave the scene alone rather than ask for ever
		}

		window.obsstudio.setCurrentScene(wanted);
	}

	// What OBS this source is running in, as far as the settings page needs to know: the scenes
	// it has, so there is something to choose from, and what this source is allowed to do, so
	// the page can say when it is not allowed to switch at all. Asking OBS costs nothing - it
	// is the program this page is running inside - so it is asked every time round and the
	// site is only written to when the answer is not the one it already has.
	function report()
	{
		if (!window.obsstudio.getControlLevel)
		{
			return;
		}

		window.obsstudio.getControlLevel(function(level)
		{
			if (!window.obsstudio.getScenes)
			{
				send(level, []);
				return;
			}
			window.obsstudio.getScenes(function(scenes) { send(level, scenes); });
		});
	}

	// An empty list is not sent, and nor is one sent for an OBS that would not answer at all:
	// not being able to ask what scenes there are is not the same as there being none, and the
	// site keeps this to draw the buttons that switch them. A source whose page permissions are
	// too low to enumerate them used to report an empty list and take the buttons away from
	// everybody - including the buttons that would have taken back a standing order.
	function send(level, scenes)
	{
		if (!scenes || !scenes.length)
		{
			scenes = null;
		}
		var list = (scenes === null) ? null : JSON.stringify(scenes);
		if (list === reportedScenes && level === reportedLevel)
		{
			return; // the site already knows this
		}
		reportedScenes = list;
		reportedLevel = level;

		var body = new URLSearchParams(params);
		body.set('op', 'scenes');
		body.set('control_level', level);
		if (list !== null)
		{
			body.set('scenes', list);
		}
		fetch('../../api/ops/stream.php', {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		}).catch(function(error)
		{
			// It did not get there, so it is not something the site knows after all.
			reportedScenes = null;
			reportedLevel = null;
		});
	}
}
