var mr = new function()
{
	//--------------------------------------------------------------------------------------
	// profile
	//--------------------------------------------------------------------------------------
	this.createAccount = function(name, email)
	{
		dlg.form("form/account_create.php", function(){}, 600);
	}

	this.initProfile = function()
	{
		dlg.form("form/profile_init.php", refr, 600);
	}

	this.changePassword = function()
	{
		dlg.form("form/password_change.php", refr, 400);
	}

	this.mobileStyleChange = function()
	{
		json.post("api/ops/account.php", { op: "site_style", style: $('#mobile').val() }, refr);
	}

	this.browserLangChange = function(l)
	{
		json.post("api/ops/account.php", { op: "browser_lang", lang: l }, refr);
	}

	this.resetPassword = function()
	{
		dlg.form("form/password_reset.php", refr, 400);
	}

	//--------------------------------------------------------------------------------------
	// administration
	//--------------------------------------------------------------------------------------
	this.lockSite = function(val)
	{
		if (val)
		{
			json.post("api/ops/repair.php", { op: 'lock' }, refr);
		}
		else
		{
			json.post("api/ops/repair.php", { op: 'unlock' }, refr);
		}
	}
	
	//--------------------------------------------------------------------------------------
	// langs
	//--------------------------------------------------------------------------------------
	this.getLangs = function(prefix)
	{
		if (!isSet(prefix))
		{
			prefix = "";
		}
		
		var elem = $('#' + prefix + 'langs');
		if (elem.length > 0)
		{
			return elem.val();
		}
		
		var langs = 0;
		elem = $('#' + prefix + 'en');
		if (elem.length > 0 && elem.attr('checked'))
		{
			langs |= 1;
		}
		
		elem = $('#' + prefix + 'ru');
		if (elem.length > 0 && elem.attr('checked'))
		{
			langs |= 2;
		}
		
		elem = $('#' + prefix + 'ua');
		if (elem.length > 0 && elem.attr('checked'))
		{
			langs |= 4;
		}
		return langs;
	}

	this.setLangs = function(langs, prefix)
	{
		if (!isSet(prefix))
		{
			prefix = "";
		}
		
		var elem = $('#' + prefix + 'en');
		if (elem.length > 0)
		{
			elem.prop('checked', (langs & 1) != 0);
		}
		
		elem = $('#' + prefix + 'ru');
		if (elem.length > 0)
		{
			elem.prop('checked', (langs & 2) != 0);
		}
		
		elem = $('#' + prefix + 'ua');
		if (elem.length > 0)
		{
			elem.prop('checked', (langs & 4) != 0);
		}
	}

	//--------------------------------------------------------------------------------------
	// note
	//--------------------------------------------------------------------------------------
	this.editNote = function(id)
	{
		dlg.form("form/note_edit.php?note=" + id, refr);
	}

	this.deleteNote = function(id, confirmMessage)
	{
		function _delete()
		{
			json.post("api/ops/note.php", { op: 'delete', note_id: id }, refr);
		}

		if (isString(confirmMessage))
		{
			dlg.yesNo(confirmMessage, null, null, _delete);
		}
		else
		{
			_delete();
		}
	}

	this.upNote = function(id)
	{
		json.post("api/ops/note.php", { op: 'up', note_id: id, up: "" }, refr);
	}

	this.createNote = function(clubId)
	{
		dlg.form("form/note_create.php?club=" + clubId, refr);
	}

	//--------------------------------------------------------------------------------------
	// advert
	//--------------------------------------------------------------------------------------
	this.editAdvert = function(id)
	{
		dlg.form("form/advert_edit.php?advert=" + id, refr);
	}

	this.deleteAdvert = function(id, confirmMessage)
	{
		function _delete()
		{
			json.post("api/ops/advert.php", { op: 'delete', advert_id: id }, refr);
		}

		if (isString(confirmMessage))
		{
			dlg.yesNo(confirmMessage, null, null, _delete);
		}
		else
		{
			_delete();
		}
	}

	this.createAdvert = function(clubId)
	{
		dlg.form("form/advert_create.php?club=" + clubId, refr);
	}

	//--------------------------------------------------------------------------------------
	// Sounds
	//--------------------------------------------------------------------------------------
	this.editSound = function(id)
	{
		dlg.form("form/sound_edit.php?sound_id=" + id, refr, 500);
	}

	this.deleteSound = function(id, confirmMessage)
	{
		function _delete()
		{
			json.post("api/ops/sound.php", { op: 'delete', sound_id: id }, refr);
		}

		if (isString(confirmMessage))
		{
			dlg.yesNo(confirmMessage, null, null, _delete);
		}
		else
		{
			_delete();
		}
	}

	this.createSound = function(clubId, userId)
	{
		var url = "form/sound_create.php";
		var delim = '?';
		if (clubId)
		{
			url += delim + "club_id=" + clubId
			delim = '&';
		}
		if (userId)
		{
			url += delim + 'user_id=' + userId;
		}
		dlg.form(url, refr, 500);
	}

	//--------------------------------------------------------------------------------------
	// address
	//--------------------------------------------------------------------------------------
	this.createAddr = function(clubId)
	{
		dlg.form("form/address_create.php?club=" + clubId, refr, 600);
	}

	this.restoreAddr = function(addrId)
	{
		json.post("api/ops/address.php", { op: "restore", address_id: addrId }, refr);
	}

	this.closeAddr = function(addrId)
	{
		json.post("api/ops/address.php", { op: "close", address_id: addrId }, refr);
	}

	this.genAddr = function(addrId)
	{
		dlg.form("form/address_geo.php?id=" + addrId, refr, 400);
	}

	this.editAddr = function(addrId)
	{
		dlg.form("form/address_edit.php?id=" + addrId, function(obj)
		{
			var changed = isSet(obj.changed) && obj.changed;
			if (changed)
			{
				dlg.form("form/address_geo.php?id=" + addrId, refr, 400, refr);
			}
			else
			{
				refr();
			}
		}, 600);
	}

	//--------------------------------------------------------------------------------------
	// city
	//--------------------------------------------------------------------------------------
	this.createCity = function()
	{
		dlg.form("form/city_create.php", refr);
	}

	this.deleteCity = function(id)
	{
		dlg.form("form/city_delete.php?id=" + id, refr);
	}

	this.editCity = function(id)
	{
		dlg.form("form/city_edit.php?id=" + id, refr);
	}

	//--------------------------------------------------------------------------------------
	// club
	//--------------------------------------------------------------------------------------
	this.createClub = function()
	{
		dlg.form("form/club_create.php", function(data) { goTo("club_main.php?bck=1&id=" + data.club_id); }, 600);
	}

	this.restoreClub = function(id)
	{
		json.post("api/ops/club.php", { op: "restore", club_id: id }, refr);
	}

	this.closeClub = function(id)
	{
		json.post("api/ops/club.php", { op: "close", club_id: id }, refr);
	}

	this.editClub = function(id)
	{
		dlg.form("form/club_edit.php?id=" + id, refr, 600);
	}

	this.joinClub = function(id)
	{
		json.post("api/ops/club.php", { op: 'add_member', club_id: id }, refr);
	}

	this.quitClub = function(id, confirmMessage)
	{
		function proceed()
		{
			json.post("api/ops/club.php", { op: 'remove_member', club_id: id }, refr);
		}
		
		if (isString(confirmMessage))
		{
			dlg.yesNo(confirmMessage, null, null, proceed);
		}
		else
		{
			proceed();
		}
	}

	this.addClubMember = function(id, onSuccess)
	{
		if (!isSet(onSuccess))
			onSuccess = refr;
		dlg.form("form/registration_create.php?club_id=" + id, onSuccess, 400);
	}

	this.removeClubMember = function(userId, clubId)
	{
		json.post("api/ops/club.php", { op: "remove_member", club_id: clubId, user_id: userId }, refr);
	}
	
	//--------------------------------------------------------------------------------------
	// league
	//--------------------------------------------------------------------------------------
	this.createLeague = function()
	{
		dlg.form("form/league_create.php", refr, 600);
	}

	this.restoreLeague = function(id)
	{
		json.post("api/ops/league.php", { op: "restore", league_id: id }, refr);
	}

	this.closeLeague = function(id)
	{
		json.post("api/ops/league.php", { op: "close", league_id: id }, refr);
	}

	this.editLeague = function(id)
	{
		dlg.form("form/league_edit.php?id=" + id, refr, 600);
	}

	this.acceptLeague = function(id)
	{
		dlg.form("form/league_accept.php?id=" + id, refr, 600);
	}

	this.declineLeague = function(id)
	{
		dlg.form("form/league_decline.php?id=" + id, refr);
	}
	
	// A user and the roles they are given, in a league or in a series. Which roles are on offer
	// is the dialog's business: a league has no players of its own.
	this.addLeagueUser = function(leagueId)
	{
		dlg.form("form/add_permissions.php?league_id=" + leagueId, refr, 500);
	}
	
	this.addSeriesUser = function(seriesId)
	{
		dlg.form("form/add_permissions.php?series_id=" + seriesId, refr, 500);
	}
	
	this.editLeagueAccess = function(userId, leagueId)
	{
		dlg.form("form/user_access.php?user_id=" + userId + "&league_id=" + leagueId, refr, 400);
	}
	
	this.editSeriesAccess = function(userId, seriesId)
	{
		dlg.form("form/user_access.php?user_id=" + userId + "&series_id=" + seriesId, refr, 400);
	}
	
	this.removeSeriesUser = function(seriesId, userId, confirmMessage)
	{
		function _remove()
		{
			json.post("api/ops/series.php", { op: "remove_user", series_id: seriesId, user_id: userId }, refr);
		}
		
		if (isString(confirmMessage))
		{
			dlg.yesNo(confirmMessage, null, null, _remove);
		}
		else
		{
			_remove();
		}
	}
	
	this.removeLeagueUser = function(leagueId, userId, confirmMessage)
	{
		function _remove()
		{
			json.post("api/ops/league.php", { op: "remove_user", league_id: leagueId, user_id: userId }, refr);
		}
		
		if (isString(confirmMessage))
		{
			dlg.yesNo(confirmMessage, null, null, _remove);
		}
		else
		{
			_remove();
		}
	}
	
	this.editLeagueRules = function(leagueId)
	{
		dlg.form("form/league_rules_edit.php?league_id=" + leagueId, refr);
	}
	
	this.addLeagueClub = function(leagueId)
	{
		dlg.form("form/league_add_club.php?league_id=" + leagueId, refr, 500);
	}
	
	this.removeLeagueClub = function(leagueId, clubId)
	{
		dlg.form("form/league_remove_club.php?league_id=" + leagueId + "&club_id=" + clubId, refr, 500);
	}
	
	this.acceptLeagueClub = function(leagueId, clubId)
	{
		json.post("api/ops/league.php", { op: "add_club", league_id: leagueId, club_id: clubId}, refr);
	}
	
	//--------------------------------------------------------------------------------------
	// country
	//--------------------------------------------------------------------------------------
	this.createCountry = function()
	{
		dlg.form("form/country_create.php", refr);
	}

	this.deleteCountry = function(id)
	{
		dlg.form("form/country_delete.php?id=" + id, refr);
	}

	this.editCountry = function(id)
	{
		dlg.form("form/country_edit.php?id=" + id, refr);
	}

	//--------------------------------------------------------------------------------------
	// event
	//--------------------------------------------------------------------------------------
	this.createEvent = function(clubId, now)
	{
		if (clubId)
		{
			var url = "form/event_create.php?club_id=" + clubId;
			if (now)
				url += '&now=1';
			
			// The invitation is not offered by itself: it is made on the tab of the mailings.
			dlg.form(url, refr);
		}
		else
			dlg.infoForm("form/event_create_select_club.php?now=" + (now ? 1 : 0));
	}
	
	this.createRound = function(tournamentId, now)
	{
		dlg.form("form/round_create.php?tournament_id=" + tournamentId + "&now=" + (now ? 1 : 0), refr);
	}
	
	this.restoreEvent = function(id)
	{
		json.post("api/ops/event.php", { op: "restore", event_id: id }, function(obj)
		{
			dlg.form("form/event_mailing_create.php?events=" + id + '&type=4', refr, 640, refr, true);
		});
	}

	this.deleteEvent = function(id, backUrl)
	{
		dlg.form("form/event_delete.php?event_id=" + id, function() { goTo(backUrl); }, 400);
	}

	this.editEvent = function(id)
	{
		// A change of the time or the address is not told to the players by itself: a mailing is
		// made on the tab of the mailings, when it is wanted.
		dlg.form("form/event_edit.php?event_id=" + id, refr);
	}

	this.createEventMailing = function(events, mailingType)
	{
		var url = "form/event_mailing_create.php?events=" + events;
		if (isNumber(mailingType))
		{
			url += '&type=' + mailingType;
		}
		dlg.form(url, refr, 640, refr, true);
	}
	
	this.editEventMailing = function(mailingId)
	{
		dlg.form('form/event_mailing_edit.php?mailing_id=' + mailingId, refr, 640);
	}
	
	this.deleteEventMailing = function(mailingId)
	{
		json.post("api/ops/event.php", { op: "delete_mailing", mailing_id: mailingId }, refr);
	}

	this.attendEvent = function(id, url)
	{
		dlg.form("form/event_attend.php?id=" + id, function()
		{
			goTo(url);
		});
	}

	this.passEvent = function(id, url, message)
	{
		json.post("api/ops/event.php", { op: "attend", event_id: id, odds: 0 }, function()
		{
			if (isSet(message))
				dlg.info(message, null, null, function() { goTo(url); });
			else
				goTo(url);
		});
	}

	this.extendEvent = function(id)
	{
		dlg.form("form/event_extend.php?id=" + id, refr, 400);
	}
	
	// The dialog asks what kind of tournament, which is what decides whether the event stays whole
	// as the only round of it or is dealt out into the sittings of a season - see the to_tournament
	// op in api/ops/event.php. Its Ok is the confirmation this used to ask for on its own.
	this.convertEventToTournament = function(id)
	{
		dlg.form("form/event_to_tournament.php?id=" + id, function(data)
		{
			goTo("tournament_info.php?id=" + data.tournament_id);
		}, 400);
	}
	
	this.addEventReg = function(id, onSuccess)
	{
		if (!isSet(onSuccess))
			onSuccess = refr;
		dlg.form("form/registration_create.php?event_id=" + id, onSuccess, 400);
	}

	this.removeEventReg = function(userId, eventId, confirmMessage)
	{
		function _remove()
		{
			json.post("api/ops/event.php", { op: "remove_registration", event_id: eventId, user_id: userId }, refr);
		}
		
		if (isString(confirmMessage))
		{
			dlg.yesNo(confirmMessage, null, null, _remove);
		}
		else
		{
			_remove();
		}
	}
	
	// Adding a recording to a round. Where the page showing this is the page of one table -
	// the stream settings - that table is handed over, and the dialog fills it in and locks
	// it: the question has already been answered by the tab the button stands on.
	this.eventCreateBroadcast = function(eventId, tableNum)
	{
		var url = "form/event_add_broadcast.php?event_id=" + eventId;
		if (tableNum > 0)
		{
			url += "&table=" + tableNum + "&fixed=1";
		}
		dlg.form(url, refr, 400);
	}

	// Puts a piece of text - an address, as a rule - in the clipboard. The modern way where the
	// browser allows it, which it does not on a page served over plain http from anywhere but
	// the machine it is read on; the old way behind that, which works everywhere and is why a
	// box is put on the page for the length of the copying and taken away again.
	this.copyText = function(text)
	{
		if (navigator.clipboard && window.isSecureContext)
		{
			navigator.clipboard.writeText(text);
			return;
		}

		var box = document.createElement("textarea");
		box.value = text;
		box.style.position = "fixed";
		box.style.left = "-1000px";
		document.body.appendChild(box);
		box.select();
		try
		{
			document.execCommand("copy");
		}
		catch (error)
		{
		}
		document.body.removeChild(box);
	}
	
	this.eventEditBroadcast = function(eventId, day, table, part)
	{
		dlg.form("form/event_edit_broadcast.php?event_id=" + eventId + '&day=' + day + '&table=' + table + '&part=' + part, refr, 400);
	}
	
	this.eventDeleteBroadcast = function(eventId, day, table, part, confirmMessage)
	{
		function _finish()
		{
			json.post("api/ops/event.php", { op: "remove_broadcast", event_id: eventId, day: day, table: table, part: part }, refr);
		}
		
		if (confirmMessage)
		{
			dlg.yesNo(confirmMessage, null, null, _finish);
		}
		else
		{
			_finish();
		}
	}
	
	//--------------------------------------------------------------------------------------
	// tournament
	//--------------------------------------------------------------------------------------
	this.createTournament = function(clubId, leagueId)
	{
		var formLink = "form/tournament_create.php?club_id=" + clubId;
		if (isNumber(leagueId))
		{
			formLink += "&league_id=" + leagueId;
		}
		dlg.form(formLink, refr, 900);
	}
	
	this.restoreTournament = function(id)
	{
		json.post("api/ops/tournament.php", { op: "restore", tournament_id: id }, refr);
	}
	
	this.deleteTournament = function(id, backUrl)
	{
		dlg.form("form/tournament_delete.php?tournament_id=" + id, function() { goTo(backUrl); }, 400);
	}

	this.finishTournament = function(id, confirmMessage, doneMessage)
	{
		function _finish()
		{
			json.post("api/ops/tournament.php", { op: "finish", tournament_id: id }, function()
			{
				if (isString(doneMessage))
				{
					dlg.info(doneMessage, null, null, refr);
				}
				else
				{
					refr();
				}
			});
		}
		
		if (isString(confirmMessage))
		{
			dlg.yesNo(confirmMessage, null, null, _finish);
		}
		else
		{
			_finish();
		}
	}

	this.editTournament = function(id)
	{
		dlg.form("form/tournament_edit.php?id=" + id, refr, 1000);
	}
	
	this.approveTournament = function(id, leagueId)
	{
		dlg.form("form/tournament_approve.php?tournament_id=" + id + "&league_id=" + leagueId, function ()
		{
			goTo("tournament_info.php?id=" + id);
		}, 600);
	}
	
	this.addTournamentReg = function(tournamentId)
	{
		dlg.form("form/registration_create.php?tournament_id=" + tournamentId, refr, 400);
	}

	this.editTournamentReg = function(tournamentId, userId)
	{
		dlg.form("form/registration_edit.php?tournament_id=" + tournamentId + "&user_id=" + userId, refr, 400);
	}

	this.removeTournamentReg = function(tournamentId, userId, confirmMessage)
	{
		function _remove()
		{
			json.post("api/ops/tournament.php", { op: "remove_registration", tournament_id: tournamentId, user_id: userId }, refr);
		}
		
		if (isString(confirmMessage))
		{
			dlg.yesNo(confirmMessage, null, null, _remove);
		}
		else
		{
			_remove();
		}
	}
	
	this.acceptTournamentReg = function(tournamentId, userId)
	{
		json.post("api/ops/tournament.php", { op: "accept_registration", tournament_id: tournamentId, user_id: userId }, refr);
	}
	
	this.attendTournament = function(tournamentId, isTeam, noUser)
	{
		function _attend()
		{
			if (isTeam)
				dlg.form("form/registration_create.php?self=1&tournament_id=" + tournamentId, refr, 400);
			else
				json.post("api/ops/tournament.php", { op: "add_registration", tournament_id: tournamentId }, refr);
		}
		
		if (noUser)
		{
			loginDialog('', '', _attend);
		}
		else
		{
			_attend();
		}
	}
	
	this.unattendTournament = function(tournamentId, confirmMessage)
	{
		function _unattend()
		{
			json.post("api/ops/tournament.php", { op: "remove_registration", tournament_id: tournamentId }, refr);
		}

		if (confirmMessage)
		{
			dlg.yesNo(confirmMessage, null, null, _unattend);
		}
		else
		{
			_unattend();
		}
	}
	
	//--------------------------------------------------------------------------------------
	// series
	//--------------------------------------------------------------------------------------
	this.createSeries = function(leagueId)
	{
		dlg.form("form/series_create.php?league_id=" + leagueId, refr, 900);
	}

	this.createClubSeries = function(clubId)
	{
		dlg.form("form/series_create.php?club_id=" + clubId, refr, 900);
	}
	
	this.restoreSeries = function(id)
	{
		json.post("api/ops/series.php", { op: "restore", series_id: id }, refr);
	}

	this.cancelSeries = function(id, confirmMessage)
	{
		function _cancel()
		{
			json.post("api/ops/series.php", { op: "cancel", series_id: id }, refr)
		}
		
		if (isString(confirmMessage))
		{
			dlg.yesNo(confirmMessage, null, null, _cancel);
		}
		else
		{
			_cancel();
		}
	}

	this.editSeries = function(id)
	{
		dlg.form("form/series_edit.php?id=" + id, refr);
	}

	this.editSeriesRules = function(seriesId)
	{
		dlg.form("form/series_rules_edit.php?series_id=" + seriesId, refr);
	}

	this.transferSeries = function(seriesId)
	{
		dlg.form("form/series_transfer.php?series_id=" + seriesId, refr, 600);
	}

	this.addSeriesClub = function(seriesId)
	{
		dlg.form("form/series_add_club.php?series_id=" + seriesId, refr, 500);
	}

	this.removeSeriesClub = function(seriesId, clubId, confirmMessage)
	{
		function _remove()
		{
			json.post("api/ops/series.php", { op: "remove_club", series_id: seriesId, club_id: clubId }, refr);
		}

		if (isString(confirmMessage))
		{
			dlg.yesNo(confirmMessage, null, null, _remove);
		}
		else
		{
			_remove();
		}
	}
	
	this.finishSeries = function(id, confirmMessage, doneMessage)
	{
		function _finish()
		{
			json.post("api/ops/series.php", { op: "finish", series_id: id }, function()
			{
				if (isString(doneMessage))
				{
					dlg.info(doneMessage, null, null, refr);
				}
				else
				{
					refr();
				}
			});
		}
		
		if (isString(confirmMessage))
		{
			dlg.yesNo(confirmMessage, null, null, _finish);
		}
		else
		{
			_finish();
		}
	}

	//--------------------------------------------------------------------------------------
	// scoring system
	//--------------------------------------------------------------------------------------
	this.deleteScoringSystem = function(id, confirmMessage)
	{
		dlg.yesNo(confirmMessage, null, null, function()
		{
			json.post("api/ops/scoring.php", { op: 'delete', scoring_id: id }, refr);
		});
	}

	this.createScoringSystem = function(clubId, leagueId)
	{
		var url = "form/scoring_create.php";
		var delim = "?";
		if (clubId)
		{
			url += delim + "club=" + clubId;
			delim = "&";
		}
		if (leagueId)
		{
			url += delim + "league=" + leagueId;
		}
		dlg.form(url, refr, 600);
	}

	this.editScoringSystem = function(id)
	{
		goTo("scoring.php?bck=1&id=" + id);
	}
	
	this.showScoring = function(name)
	{
		var n = $('#' + name + '-night1');
		var d = $('#' + name + '-difficulty');
		var flags = 0;
		if (n.length > 0 || d.length > 0)
		{
			if (!n.prop('checked'))
			{
				flags |= /*SCORING_OPTION_NO_NIGHT_KILLS*/1;
			}
			if (!d.prop('checked'))
			{
				flags |= /*SCORING_OPTION_NO_GAME_DIFFICULTY*/2;
			}
		}
		dlg.infoForm("form/scoring_show.php" + 
			"?id=" + $('#' + name + '-sel').val() + 
			"&version=" + $('#' + name + '-ver').val() +
			"&nid=" + $('#' + name + '-norm-sel').val() + 
			"&nver=" + $('#' + name + '-norm-ver').val() +
			"&ops_flags=" + flags);
	}
	
	this.showPlayerTournamentNorm = function(playerId, tournamentId)
	{
		dlg.infoForm("form/scoring_normalization_show.php" + 
			"?nid=" + $('#' + name + '-norm-sel').val() + 
			"&nver=" + $('#' + name + '-norm-ver').val() +
			"&pid=" + playerId +
			"&tid=" + tournamentId);
	}
	
	this.onChangeScoring = function(name, version, changed)
	{
		var scoringId = $('#' + name + '-sel').val();
		json.get("api/get/scorings.php?scoring_id=" + scoringId, function(data)
		{
			var s = data.scorings[0];
			var c = $('#' + name + '-ver');
			c.find('option').remove();
			var v1 = null;
			for (var v of s.versions)
			{
				c.append($('<option>').val(v.version).text(v.version));
				if (v.version == version)
				{
					v1 = v;
				}
			}
			if (!v1)
			{
				v1 = v;
			}
			c.val(v1.version);
			mr.onChangeScoringVersion(name, v1, changed);
		});
	}
	
	this.onChangeScoringVersion = function(name, scoring, changed)
	{
		if (scoring)
		{
			var night1Disabled = !isSet(scoring.rules.night1) || !Array.isArray(scoring.rules.night1) || scoring.rules.night1.length == 0;
			var difDisabled = true;
			for (var s in scoring.rules)
			{
				for (var p of scoring.rules[s])
				{
					if (isString(p.points) && p.points.toLowerCase().includes('difficulty'))
					{
						difDisabled = false;
						break;
					}
				}
			}
			
			var d = $('#' + name + '-night1').prop("disabled", night1Disabled);
			if (night1Disabled) 
			{
				d.prop("checked", false);
			}
			d = $('#' + name + '-difficulty').prop("disabled", difDisabled);
			if (difDisabled) 
			{
				d.prop("checked", false);
			}
			mr.onChangeScoringOptions(name, changed);
		}
		else
		{
			json.get("api/get/scorings.php?scoring_id=" + $('#' + name + '-sel').val() + "&scoring_version=" + $('#' + name + '-ver').val(), function(data)
			{
				mr.onChangeScoringVersion(name, data.scorings[0].versions[0], changed);
			});
		}
	}
	
	this.onChangeNormalizer = function(name, version, changed)
	{
		var normalizerId = $('#' + name + '-norm-sel').val();
		var versionDiv = $('#' + name + '-norm-version');
		if (normalizerId > 0)
		{
			json.get("api/get/normalizers.php?normalizer_id=" + normalizerId, function(data)
			{
				var s = data.normalizers[0];
				var c = $('#' + name + '-norm-ver');
				c.find('option').remove();
				var v1 = null;
				for (var v of s.versions)
				{
					c.append($('<option>').val(v.version).text(v.version));
					if (v.version == version)
					{
						v1 = v;
					}
				}
				if (!v1)
				{
					v1 = v;
				}
				c.val(v1.version);
				versionDiv.css('visibility', 'visible');
				mr.onChangeNormalizerVersion(name, changed);
			});
		}
		else
		{
			versionDiv.css('visibility', 'hidden');
			mr.onChangeNormalizerVersion(name, changed);
		}
	}
	
	this.onChangeNormalizerVersion = function(name, changed)
	{
		mr.onChangeScoringOptions(name, changed);
	}
	
	this.onChangeScoringOptions = function(name, changed)
	{
		if (changed)
		{
			var ops = {};
			var n = $('#' + name + '-night1');
			var d = $('#' + name + '-difficulty');
			var w = $('#' + name + '-weight');
			var g = $('#' + name + '-group');
			if (n.length > 0 || d.length > 0)
			{
				var flags = 0;
				if (!n.prop('checked'))
				{
					flags |= /*SCORING_OPTION_NO_NIGHT_KILLS*/1;
				}
				if (!d.prop('checked'))
				{
					flags |= /*SCORING_OPTION_NO_GAME_DIFFICULTY*/2;
				}
				ops.flags = flags;
			}
			if (w.length > 0)
			{
				var weight = parseFloat(w.val());
				if (Math.abs(weight - 1) > Number.EPSILON)
				{
					ops.weight = weight;
				}
			}
			if (g.length > 0 && g.val())
			{
				ops.group = g.val();
			}
			changed(
			{
				sId: $('#' + name + '-sel').val(),
				sVer: $('#' + name + '-ver').val(), 
				nId: $('#' + name + '-norm-sel').val(),
				nVer: $('#' + name + '-norm-ver').val(), 
				ops: ops
			});
		}
	}
	
	// functions is an optional comma separated list of names to offer. Without it the dialog
	// lists the tournament scoring functions.
	this.functionHelp = function(functions)
	{
		var url = "form/function_help.php";
		if (functions)
		{
			url += "?functions=" + encodeURIComponent(functions);
		}
		dlg.infoForm(url, 600);
	}
	
	//--------------------------------------------------------------------------------------
	// scoring normalizers
	//--------------------------------------------------------------------------------------
	this.deleteNormalizer = function(id, confirmMessage)
	{
		dlg.yesNo(confirmMessage, null, null, function()
		{
			json.post("api/ops/normalizer.php", { op: 'delete', normalizer_id: id }, refr);
		});
	}

	this.createNormalizer = function(clubId, leagueId)
	{
		var url = "form/normalizer_create.php";
		var delim = "?";
		if (clubId)
		{
			url += delim + "club=" + clubId;
			delim = "&";
		}
		if (leagueId)
		{
			url += delim + "league=" + leagueId;
		}
		dlg.form(url, refr, 600);
	}

	this.editNormalizer = function(id)
	{
		goTo("normalizer.php?bck=1&id=" + id);
	}
	
	//--------------------------------------------------------------------------------------
	// gaining system
	//--------------------------------------------------------------------------------------
	this.deleteGainingSystem = function(id, confirmMessage)
	{
		dlg.yesNo(confirmMessage, null, null, function()
		{
			json.post("api/ops/gaining.php", { op: 'delete', gaining_id: id }, refr);
		});
	}

	this.createGainingSystem = function(leagueId, clubId)
	{
		var url = "form/gaining_create.php";
		var delim = "?";
		if (leagueId)
		{
			url += delim + "league=" + leagueId;
			delim = "&";
		}
		if (clubId)
		{
			url += delim + "club=" + clubId;
		}
		dlg.form(url, refr, 600);
	}

	this.editGainingSystem = function(id)
	{
		goTo("gaining.php?bck=1&id=" + id);
	}
	
	this.showGaining = function(name)
	{
		dlg.infoForm("form/gaining_show.php" + 
			"?id=" + $('#' + name + '-sel').val() + 
			"&version=" + $('#' + name + '-ver').val());
	}
	
	//--------------------------------------------------------------------------------------
	// game
	//--------------------------------------------------------------------------------------
	this.deleteGame = function(gameId, confirmMessage, onSuccess)
	{
		if (!isSet(onSuccess))
			onSuccess = refr;
		dlg.yesNo(confirmMessage, null, null, function()
		{
			json.post("api/ops/game.php", { op: 'delete', game_id: gameId }, onSuccess);
		});
	}
	
	this.editGame = function(gameId)
	{
		dlg.form("form/game_raw_edit.php?game_id=" + gameId, refr, 1200);
	}
	
	this.setGameVideo = function(gameId)
	{
		dlg.form("form/game_video_edit.php?game=" + gameId, refr, 600);
	}
	
	this.watchGameVideo = function(gameId)
	{
		dlg.infoForm("form/game_video.php?game=" + gameId);
	}
	
	this.fiimGameForm = function(gameId)
	{
		window.open('game_fiim_form.php?game_id=' + gameId, '_blank').focus();
	}
	
	this.gameBonus = function(gameId, playerNum)
	{
		dlg.form("form/game_bonus.php?game_id=" + gameId + '&player_num=' + playerNum, refr, 500);
	}
	
	this.currentGameBonus = function(eventId, tableNum, gameNum, playerNum)
	{
		dlg.form("form/game_bonus.php?event_id=" + eventId + '&table_num=' + tableNum + '&game_num=' + gameNum + '&player_num=' + playerNum, refr, 500);
	}
	
	this.ownGame = function(eventId, tableNum, gameNum, userId, promptStr)
	{
		function _own()
		{
			// The game is opened once the site says it has been handed over, and not at the same
			// moment as the asking. goTo() was being called here rather than passed along, so the
			// browser set off for the game while the request to be given it was still in the air,
			// and the two raced: when the page got there first it was told the game still belongs
			// to somebody else and came up empty.
			json.post(
				"api/ops/game.php",
				{op:'own_current', event_id: eventId, "table_num": tableNum, "game_num": gameNum},
				function()
				{
					goTo('game.php?event_id=' + eventId + '&table_num=' + tableNum + '&game_num=' + gameNum);
				});
		}

		if (isString(promptStr))
		{
			dlg.yesNo(promptStr, null, null, _own);
		}
		else
		{
			_own();
		}
	}
	
	//--------------------------------------------------------------------------------------
	// game objections
	//--------------------------------------------------------------------------------------
	this.gotoObjections = function(gameId, back)
	{
		var url = "view_game_objections.php?auto&gametime=-1&id=" + gameId;
		if (!isBool(back) || back)
			url += "&bck=1";
		goTo(url);
	}
	
	this.createObjection = function(gameId)
	{
		dlg.form("form/objection_create.php?game_id=" + gameId, refr, 600);
	}
	
	this.editObjection = function(objectionId)
	{
		dlg.form("form/objection_edit.php?objection_id=" + objectionId, refr, 600);
	}
	
	this.replyObjection = function(objectionId)
	{
		dlg.form("form/objection_create.php?parent_id=" + objectionId, refr, 600);
	}
	
	this.deleteObjection = function(objectionId, confirmMessage)
	{
		function _delete()
		{
			json.post("api/ops/objection.php", { op: 'delete', objection_id: objectionId }, refr);
		}

		if (isString(confirmMessage))
		{
			dlg.yesNo(confirmMessage, null, null, _delete);
		}
		else
		{
			_delete();
		}
	}
	
	this.respondObjection = function(objectionId)
	{
		dlg.form("form/objection_respond.php?objection_id=" + objectionId, refr, 600);
	}
	
	//--------------------------------------------------------------------------------------
	// find
	//--------------------------------------------------------------------------------------
	this.gotoFind = function(data)
	{
		goTo({ page: -data.id });
	}
	
	//--------------------------------------------------------------------------------------
	// user
	//--------------------------------------------------------------------------------------
	this.editUserAccess = function(userId)
	{
		dlg.form("form/user_access.php?user_id=" + userId, refr, 400);
	}
	
	this.editClubAccess = function(userId, clubId)
	{
		dlg.form("form/user_access.php?user_id=" + userId + "&club_id=" + clubId, refr, 400);
	}
	
	this.editEventAccess = function(userId, eventId)
	{
		dlg.form("form/user_access.php?user_id=" + userId + "&event_id=" + eventId, refr, 400);
	}
	
	// The dialog that changes the set of pictures of an object - up to 16 of them, one of which it
	// wears. The kind is named by the letter the pictures of that kind carry on the page - their
	// PIC_CODE; the secondary id is the competition a photo of a player is for, and nothing at all
	// for every other kind.
	this.changeIcon = function(type, id, secondaryId)
	{
		let url = "form/icon.php?type=" + type + "&id=" + id;
		if (secondaryId)
		{
			url += "&secondary_id=" + secondaryId;
		}
		dlg.infoForm(url, 560);
	}
	
	this.editUser = function(userId)
	{
		dlg.form("form/account_edit.php?user_id=" + userId, refr, 800);
	}
	
	//--------------------------------------------------------------------------------------
	// comments
	//--------------------------------------------------------------------------------------
	this.showComments = function(object_name, object_id, limit, show_all, edit_class)
	{
		var url = "show_comments.php?" + object_name + "=" + object_id;
		if (isNumber(limit))
		{
			url += "&limit=" + limit;
		}
		
		if (isSet(edit_class))
		{
			url += "&class=" + edit_class;
		}
		
		if (isSet(show_all) && show_all)
		{
			url += "&all";
		}
		
		html.get(url, function(text, title)
		{
			$('#comments').html(text);
			$("#comment").keypress(function (e)
			{
				if (e.which == 13 && !e.shiftKey) 
				{
					var message = $("#comment").val().trim();
					if (message.length > 0)
					{
						json.post("api/ops/" + object_name + ".php", { op: "comment", id: object_id, comment: message }, function()
						{
							$("#comment").val("");
							mr.showComments(object_name, object_id, limit, show_all, edit_class);
						});
					}
					return false;
				}
			});			
		});
	}
	
    this.checkCommentArea = function()
	{
		var elem = document.getElementById("comment");
		var val = elem.scrollHeight;
		var h = elem.offsetHeight;
		var cal = parseInt(h) - 2;
		if (val > cal)
		{
			var fontSize = parseInt($('#comment').css("fontSize"));
			cal = cal + fontSize;
			$('#comment').css('height', cal + 'px');
		}
    }
	
	//--------------------------------------------------------------------------------------
	// videos
	//--------------------------------------------------------------------------------------
	this.createVideo = function(vtype, clubId, eventId, tournamentId)
	{
		var url = "form/video_create.php?vtype=" + vtype;
		if (clubId)
		{
			url += '&club_id=' + clubId;
		}
		if (eventId)
		{
			url += '&event_id=' + eventId;
		}
		if (tournamentId)
		{
			url += '&tournament_id=' + tournamentId;
		}
		dlg.form(url, refr, 600);
	}
	
	this.editVideo = function(videoId)
	{
		dlg.form("form/video_edit.php?id=" + videoId, refr, 600);
	}
	
	this.deleteVideo = function(videoId, confirmMessage, urlToGo)
	{
		dlg.yesNo(confirmMessage, null, null, function()
		{
			json.post("api/ops/video.php", { 'op': 'delete', 'video_id': videoId  }, function() { goTo(urlToGo); });
		});
	}
	
	this.showVideoUsers = function(videoId)
	{
		var url = "form/video_users.php?id=" + videoId;
		html.get(url, function(text, title)
		{
			$('#tagged').html(text);
			var tagControl = $("#tag_user");
			if (isObject(tagControl))
			{
				tagControl.autocomplete(
				{ 
					source: function( request, response )
					{
						$.getJSON("api/control/user.php",
						{
							num: 8,
							term: tagControl.val()
						}, response);
					}
					, select: function(event, ui) { mr.tagVideo(ui.item.id, videoId); }
					, minLength: 0
				})
				.on("focus", function () { $(this).autocomplete("search", ''); });
			}
		});
	}
	
	this.tagVideo = function(userId, videoId)
	{
		json.post("api/ops/video.php", { 'op': 'tag', 'video_id': videoId, 'user_id': userId }, function() 
		{ 
			mr.showVideoUsers(videoId);
		});
	}
	
	this.untagVideo = function(userId, videoId)
	{
		json.post("api/ops/video.php", { 'op': 'untag', 'video_id': videoId, 'user_id': userId }, function()
		{
			mr.showVideoUsers(videoId);
		});
	}

	//--------------------------------------------------------------------------------------
	// seating
	//--------------------------------------------------------------------------------------
	// Optimizing runs in slices, in a dialog of its own. The optimizer script is the one the
	// background collector runs, and asking it for a few seconds at a time is what lets the page
	// follow along - rather than sending the user to another tab to watch a log and telling them
	// to leave it open. The dialog is modal on purpose: the page behind it is showing a seating
	// that is being rewritten under it, so letting the user wander between tabs meanwhile would
	// only show them stale numbers.
	this.optimizeSeating = function(task, hash, applyToEventId)
	{
		// Mixing the neighbours finds what it is going to find in its first pass or two - see
		// SeatingMixer in include/seating.php - so it is not left running for forty minutes.
		runOptimization([{ task: task, passes: task == 'mixing' ? 20 : 300 }], hash, applyToEventId);
	}

	// Offers to optimize a seating that has just been made for a tournament. It is worth asking
	// rather than doing: the run takes minutes and the page is unusable meanwhile, and a seating
	// nobody is in a hurry about gets the same treatment from the background optimizer anyway.
	// $status is what findSeating() made of it - 'new' or 'similar' - and picks the wording. It
	// also carries what the separate "a new seating was made" message used to say, so there is
	// one dialog here rather than two in a row.
	this.offerFullOptimization = function(hash, applyToEventId, status, onDecline)
	{
		var L = mr.seatingOptLabels;
		var text = (L.offers && L.offers[status]) ? L.offers[status] : L.offer;
		dlg.yesNo(text, null, null,
			function() { mr.optimizeSeatingFully(hash, applyToEventId); },
			onDecline);
	}

	// One search does it all: who plays with whom and at which table are looked for together
	// (the server's players task - see SeatingAnnealer in include/seating.php), and the seat
	// numbers are worked out exactly every time a seating is stored. There used to be three
	// phases here, one for each measure, each mending what the one before it had cost.
	this.optimizeSeatingFully = function(hash, applyToEventId)
	{
		runOptimization([{ task: 'players', passes: 100 }], hash, applyToEventId);
	}

	function runOptimization(phases, hash, applyToEventId)
	{
		var L = mr.seatingOptLabels;
		var sliceSeconds = 8;
		// An upper bound, not a plan: a phase also ends as soon as there is nothing left to
		// improve in it, and the whole run ends when the user stops it or on an error. The bar
		// fills towards the total of every phase.
		var maxPasses = 0;
		for (var i = 0; i < phases.length; ++i) { maxPasses += phases[i].passes; }
		// stopped: the user asked for it to stop, as against stop, which an error sets too.
		var state = { stop: false, stopped: false, passes: 0, phase: 0, phasePasses: 0, improvements: 0, finished: false };
		// Reassigned as the phases go by; everything below reads it rather than the phase list.
		var task = phases[0].task;

		var body =
			'<div id="opt-dlg-msg" style="margin-bottom:10px;min-height:1.4em;"></div>' +
			'<div style="position:relative;height:22px;line-height:22px;border:1px solid #999;overflow:hidden;">' +
				'<div id="opt-dlg-fill" style="position:absolute;left:0;top:0;height:100%;width:0%;background:#7799aa;opacity:0.55;"></div>' +
				'<b id="opt-dlg-step" style="position:absolute;left:0;top:0;width:100%;text-align:center;">0 / ' + maxPasses + '</b>' +
			'</div>' +
			'<div id="opt-dlg-found" style="margin-top:8px;">' + L.found.replace('[0]', 0) + '</div>';

		// What the server is asked to run for a measure. The tables have no search of their own
		// any more: they are bettered by the one that looks for the players and the tables
		// together, which the server calls players. The bar, its percentage and the title of
		// this dialog stay about the tables - that is what the user pressed the button under.
		// The neighbours go the same way: mixing them is what the numbers task of the server does
		// with a seating whose numbers are perfect already - see _mix_task() in
		// seating_optimization.php.
		function serverTask(t)
		{
			return t == 'tables' ? 'players' : (t == 'mixing' ? 'numbers' : t);
		}

		// Name what is being optimized, falling back to the generic title when there is no task
		// to name - the "we found a similar seating" warning optimizes without one.
		function titleForTask()
		{
			return (L.titles && L.titles[task]) ? L.titles[task] : L.title;
		}

		var elem = dlg.custom(body, titleForTask(), 420,
			// Only a click stops it. Enter presses the first button of a dialog (dlg.custom in
			// common.js), and here that would end a run of half an hour with a key pressed for
			// something else - data-no-enter takes this button out of that.
			[{ text: L.stop, 'data-no-enter': 1, click: function() { state.stop = true; state.stopped = true; $('#opt-dlg-msg').text(L.stopping); } }],
			function()
			{
				state.stop = true;
				// Closed is the end of it: a pass still under way when the dialog goes must not come
				// back and put its seating into the tournament behind the user's back.
				state.finished = true;
				// The quality on the page behind is out of date now, so let the server redraw it.
				if (state.passes > 0) { window.location.reload(); }
			});

		// The focus goes to the text rather than to the button, which jQuery UI gives it to when
		// there is nothing else - where a key pressed for something else would press it.
		elem.attr('tabindex', -1).focus();

		// The bar counts the passes and the line under it counts what they found, which is all
		// there is to say while the run is going; the message line stays empty until it ends.
		function show()
		{
			var pct = Math.round(100 * Math.min(state.passes, maxPasses) / maxPasses);
			$('#opt-dlg-fill').css('width', pct + '%');
			$('#opt-dlg-step').text(state.passes + ' / ' + maxPasses);
			$('#opt-dlg-found').text(L.found.replace('[0]', state.improvements));
		}

		function allowClose()
		{
			elem.dialog('option', 'buttons', [{ text: L.close, click: function() { elem.dialog('close'); } }]);
		}

		// Only ever called with how the run ended - including a failure, which would otherwise
		// leave the dialog sitting there with no word of why it stopped.
		function finish(message)
		{
			if (state.finished) { return; }
			state.finished = true;
			show();
			$('#opt-dlg-msg').text(message);

			// A better seating is of no use to the tournament while it sits in the seatings
			// table: the event holds its own copy, and that is what the pages show and what the
			// games are played by. So put it in, rather than leaving the user to notice a
			// button later. Only ever reached before the first game is played, since the button
			// that starts all this is not shown after that.
			if (state.improvements > 0 && applyToEventId)
			{
				$('#opt-dlg-msg').text(L.applying);
				json.post('api/ops/event.php', { op: 'set_seating', event_id: applyToEventId },
					function()
					{
						$('#opt-dlg-msg').text(L.applied);
						allowClose();
					},
					function()
					{
						$('#opt-dlg-msg').text(L.applyFailed);
						allowClose();
					});
				return;
			}
			allowClose();
		}

		// Anything going wrong ends the run. The failure is usually the same one every time - the
		// seating is not in the table, say - so carrying on would only repeat it sixty times.
		function readQuality(afterwards)
		{
			json.get('api/get/seating_quality.php?hash=' + encodeURIComponent(hash), function(data)
			{
				var pct = (data && isSet(data[task])) ? data[task] : null;
				if (pct !== null) { mr.setSeatingQuality(task, pct); }
				afterwards(data, pct);
			},
			function()
			{
				state.stop = true;
				finish(L.failed);
			});
		}

		// A pass counts as having found something when the stored score went down. It does not
		// go down on every pass that made progress: the optimizer improves a copy and only
		// writes it out when a sweep ends, so the counter moves in steps rather than smoothly.
		function countPass(before, after)
		{
			if (!before || !after || !before.scores || !after.scores) { return; }
			var scoreBefore = before.scores[task];
			var scoreAfter = after.scores[task];
			if (scoreBefore !== null && scoreAfter !== null && scoreAfter < scoreBefore)
			{
				++state.improvements;
			}
		}

		function stopped()
		{
			// Said so when the user stopped it: "Finished" beside a bar at 3 of 300 reads as a
			// run that hangs.
			var message = state.stopped ? L.stopped.replace('[0]', state.passes).replace('[1]', maxPasses) : L.enough;
			readQuality(function() { finish(message); });
		}

		// Moves on to the next phase, or ends the run when that was the last one. Called both
		// when a phase runs out of passes and when it reports nothing left to improve - there is
		// no point spending the remaining passes of a phase that is already perfect.
		function nextPhase(before)
		{
			if (state.phase + 1 >= phases.length) { stopped(); return; }
			// The passes a finished phase did not need still count towards the bar, so it keeps
			// moving at an even pace instead of jumping when a phase ends early.
			state.passes += phases[state.phase].passes - state.phasePasses;
			++state.phase;
			state.phasePasses = 0;
			task = phases[state.phase].task;
			elem.dialog('option', 'title', titleForTask());
			show();
			// The scores of the phase just starting are a different measure from the one that
			// ended, so the comparison countPass() makes has to start over.
			readQuality(function(data) { runSlice(data); });
		}

		function runSlice(before)
		{
			if (state.stop) { stopped(); return; }
			if (state.phasePasses >= phases[state.phase].passes) { nextPhase(before); return; }
			++state.passes;
			++state.phasePasses;
			show();

			$.ajax({
				url: 'seating_optimization.php',
				data: { task: serverTask(task), hash: hash, time: sliceSeconds, runs: 1 },
				timeout: (sliceSeconds + 30) * 1000,
				complete: function()
				{
					if (state.finished) { return; }
					readQuality(function(after, pct)
					{
						if (state.finished) { return; }
						countPass(before, after); show();
						if (pct !== null && pct >= 100)
						{
							// Nothing left in this phase. With phases to follow that is a reason
							// to move on, not to stop.
							if (state.phase + 1 < phases.length) { nextPhase(after); }
							else { finish(L.done); }
							return;
						}
						runSlice(after);
					});
				}
			});
		}

		readQuality(function(data) { runSlice(data); });
	}

	// Replaces the event's copy of the seating with the canonical one, which the optimizer has
	// improved since the copy was taken. It is the same call the tournament preparation page
	// makes, and it reseats the players, so it asks first.
	this.updateEventSeating = function(eventId, confirmMessage)
	{
		dlg.yesNo(confirmMessage, null, null, function()
		{
			json.post('api/ops/event.php', { op: 'set_seating', event_id: eventId }, function()
			{
				window.location.reload();
			});
		});
	}

	// Texts are filled in by the page, which has the translations.
	this.seatingOptLabels = { title: 'Optimizing seating', titles: {}, offer: 'Optimize the seating now?', offers: {}, done: 'Nothing left to improve', failed: 'Could not optimize: the seating was not found', enough: 'Finished', stopped: 'Stopped at pass [0] of [1].', found: 'Better seatings found: [0]', stopping: 'Stopping after this pass...', stop: 'Stop', close: 'Close', applying: 'Applying the new seating to the tournament...', applied: 'Done. The new seating is now used by the tournament.', applyFailed: 'The seating was improved, but applying it to the tournament failed.', costs: {} };

	this.setSeatingQuality = function(task, pct)
	{
		var rounded = Math.round(pct);
		$('#opt-fill-' + task).css('width', rounded + '%');
		$('#opt-rest-' + task).css('left', rounded + '%').css('width', (100 - rounded) + '%');
		$('#opt-pct-' + task).text(rounded + '%');
	}
}

var swfu = null;

//--------------------------------------------------------------------------------------
// name control with languages support
//--------------------------------------------------------------------------------------
class NameControl
{
	// langNames are the three letter names of the languages by their codes - { en: "ENG", ... }.
	constructor(values, controlId, varName, langNames)
	{
		this.controlId = controlId;
		this.varName = varName;
		this.langNames = langNames ? langNames : {};
		this.langs = [];
		if (values)
		{
			for (const code in values)
			{
				if (code != 'name')
				{
					this.langs.push(code);
				}
			}
		}
		this.draw(values);
	}
	
	getValues()
	{
		var values = { name: $('#' + this.controlId).val() };
		for (const i in this.langs)
		{
			var code = this.langs[i];
			var control = $('#' + this.controlId + '-' + code);
			if (control.length)
			{
				values[code] = control.val();
			}
		}
		return values;
	}
	
	setValues(values)
	{
		$('#' + this.controlId).val(values.name);
		for (const i in this.langs)
		{
			var code = this.langs[i];
			var control = $('#' + this.controlId + '-' + code);
			if (control.length && values[code])
			{
				control.val(values[code]);
			}
		}
	}
	
	draw(values)
	{
		var oldValues = values;
		if (!oldValues)
		{
			oldValues = this.getValues();
		}
		var html = 
			'<table class="transp"><tr><td width="36" align="center"><img src="images/sync.png" width="20"></td><td><input id="' + this.controlId +
			'"></td><td><button id="' + this.controlId + 
			'-lang" class="icon" onMouseEnter="' + this.varName + 
			'.showLangMenu()"><img src="images/create.png"></button></td></tr>';
		for (const i in this.langs)
		{
			var code = this.langs[i];
			var langName = this.langNames[code] ? this.langNames[code] : code.toUpperCase();
			html +=
				'<tr><td align="center"><b>' + langName +
				'</b></td><td><input id="' + this.controlId +
				'-' + code + 
				'"></td><td><button class="icon" onClick="' + this.varName + 
				'.removeLang(\'' + code + '\')"><img src="images/delete.png"></button></td></tr>';
		}
		html += '</table>';
		$('#' + this.controlId + '-div').html(html);
		this.setValues(oldValues);
	}
	
	addLang(code)
	{
		var exists = false;
		for (const i in this.langs)
		{
			if (this.langs[i] == code)
			{
				exists = true;
				break;
			}
		}
		if (!exists)
		{
			this.langs.push(code);
			this.draw();
		}
		$(this.controlId + '-' + code).focus();
	}

	removeLang(code)
	{
		for (const i in this.langs)
		{
			if (this.langs[i] == code)
			{
				this.langs.splice(i, 1);
				this.draw();
				break;
			}
		}
	}

	showLangMenu()
	{
		setCurrentMenu('#' + this.controlId + '-menu');
		var langMenu = $('#' + this.controlId + '-menu').menu();
		var b = $('#' + this.controlId + '-lang');
		langMenu.show(0, function()
		{
			langMenu.position(
			{
				my: "left top",
				at: "left bottom",
				of: b
			});
			$(document).one("click", function() { setCurrentMenu(null); });
		});
	}
	
	// Replaces everything in the control with these values - the languages they have included.
	reset(values)
	{
		this.langs = [];
		for (const code in values)
		{
			if (code != 'name')
			{
				this.langs.push(code);
			}
		}
		this.draw(values);
	}

	// Whether the control holds exactly these values - the same name for all languages and the same
	// names for the same languages.
	hasValues(values)
	{
		var current = this.getValues();
		for (const code in current)
		{
			if ((current[code] ? current[code].trim() : '') != (values[code] ? values[code] : ''))
			{
				return false;
			}
		}
		for (const code in values)
		{
			if (!(code in current))
			{
				return false;
			}
		}
		return true;
	}

	fillRequest(request, name)
	{
		if (!isSet(name))
		{
			name = 'name';
		}
		var str = $('#' + this.controlId).val();
		if (str.trim().length > 0)
		{
			request[name] = str;
		}
		for (const i in this.langs)
		{
			var code = this.langs[i];
			str = $('#' + this.controlId + '-' + code).val();
			if (str.trim().length > 0)
			{
				request[name + '_' + code] = str;
			}
		}
	}

}
