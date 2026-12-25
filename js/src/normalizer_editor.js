var _data = null;
var _isDirty = false;
var _onChangeData = null;

function isNormalizerDataCorrect()
{
	return true;
}

function dirty(isDirty)
{
	// if (isDirty)
	// {
		// console.log(_data.normalizer);
	// }
    if (typeof isDirty == "boolean")
    {
		_isDirty = isDirty;
		if (_onChangeData)
		{
			_onChangeData(_data, isDirty);
		}
    }
    return _isDirty;
}

function setNormalizerVersion(version)
{
	if (_data.version != version)
	{
		_data.version = version;
		refreshNormalizerEditor();
	}
}

function createPolicy()
{
	var norm = _data.normalizer;
	var p = {};
	if (norm.policies)
	{
		var i = norm.policies.length;
		norm.policies.push(p);
		if (i > 0)
		{
			var c = getPolicyCondName(norm.policies[i-1]);
			if (c)
			{
				p[c] = {};
				initMinCondition(i);
				initMaxCondition(i);
			}
		}
	}
	else
	{
		norm.policies = [p];
	}
	refreshNormalizerEditor(true);
}

function deletePolicy(policyNum)
{
	var norm = _data.normalizer;
    norm.policies.splice(policyNum, 1);
	if (norm.policies.length == 0)
	{
		delete norm.policies;
	}
    refreshNormalizerEditor(true);
}

function onNormalizerPolicyChange()
{
	var policy = $('#normalizer-policy').val();
	var norm = _data.normalizer;
	if (policy != 0)
		norm.policy = parseInt(policy);
	else
		delete norm.policy;
	dirty(true);
}

function onPolicyConditionChange(policyNum)
{
	var policy = _data.normalizer.policies[policyNum];
	delete policy.games;
	delete policy.gamesPerc;
	delete policy.rounds;
	delete policy.roundsPerc;
	delete policy.winPerc;
	var condName = $("#policy-cond-" + policyNum).val();
	if (condName != '')
	{
		policy[condName] = {};
	}
	initMinCondition(policyNum);
	initMaxCondition(policyNum);
    refreshNormalizerEditor(true);
}

function getPolicyCondName(policy)
{
	if (policy.games)
	{
		return 'games';
	}
	else if (policy.gamesPerc)
	{
		return 'gamesPerc';
	}
	else if (policy.rounds)
	{
		return 'rounds';
	}
	else if (policy.roundsPerc)
	{
		return 'roundsPerc';
	}
	else if (policy.winPerc)
	{
		return 'winPerc';
	}
	return null;
}

function initMinCondition(policyNum)
{
	var policy = _data.normalizer.policies[policyNum];
	var prop = getPolicyCondName(policy);
	if (prop != null)
	{
		for (var i = policyNum - 1; i >= 0; --i)
		{
			var p = _data.normalizer.policies[i];
			if (p[prop] && p[prop].max)
			{
				policy[prop].min = p[prop].max;
				return;
			}
		}
		policy[prop].min = 0;
	}
}

function initMaxCondition(policyNum)
{
	var policy = _data.normalizer.policies[policyNum];
	var prop = getPolicyCondName(policy);
	if (prop != null)
		policy[prop].max = (policy[prop].min ? policy[prop].min : 0) + 10;
}

function onMinClick(policyNum)
{
	var policy = _data.normalizer.policies[policyNum];
	if ($("#policy-cond-min-def-" + policyNum).attr("checked"))
	{
		initMinCondition(policyNum);
	}
	else
	{
		var prop = getPolicyCondName(policy);
		delete policy[prop].min;
	}
    refreshNormalizerEditor(true);
}

function onCondMinChange(policyNum)
{
	var p = _data.normalizer.policies[policyNum];
	var m = parseInt($('#policy-cond-min-' + policyNum).val());
	p[getPolicyCondName(p)].min = m;
	$('#policy-cond-max-' + policyNum).prop('min', m);
    dirty(true);
}

function onCondMaxChange(policyNum)
{
	var p = _data.normalizer.policies[policyNum];
	var m = parseInt($('#policy-cond-max-' + policyNum).val());
	p[getPolicyCondName(p)].max = m;
	$('#policy-cond-min-' + policyNum).prop('max', m);
    dirty(true);
}

function onMaxClick(policyNum)
{
	var policy = _data.normalizer.policies[policyNum];
	if ($("#policy-cond-max-def-" + policyNum).attr("checked"))
	{
		initMaxCondition(policyNum);
	}
	else
	{
		var prop = getPolicyCondName(policy);
		delete policy[prop].max;
	}
    refreshNormalizerEditor(true);
}

function getCondHtml(policyNum, min, max)
{
	var str = _data.strings;
	var policy = _data.normalizer.policies[policyNum];
	var html = '';
	var minChecked = isSet(min);
	var maxChecked = isSet(max);
	
	var minMinProp = 'min="0"';
	var minMaxProp = '';
	var maxMinProp = 'min="0"';
	var maxMaxProp = '';
	var minPre = '';
	var maxPre = '';
	var post = '';
	if (policy.games)
	{
		if (isSet(policy.games.max))
			minMaxProp = ' max="' + policy.games.max + '"';
		if (isSet(policy.games.min))
		{
			maxMinProp = ' min="' + policy.games.min + '"';
			maxPre = str.cntMaxPre1;
		}
		else
		{
			maxPre = str.cntMaxPre2;
		}
		minPre = str.cntMinPre;
		post = str.gamesPost;
	}
	else if (policy.gamesPerc)
	{
		if (isSet(policy.gamesPerc.max))
			minMaxProp = ' max="' + policy.gamesPerc.max + '"';
		if (isSet(policy.gamesPerc.min))
		{
			maxMinProp = ' min="' + policy.gamesPerc.min + '"';
			maxPre = str.cntMaxPre1;
		}
		else
		{
			maxPre = str.cntMaxPre2;
		}
		maxMaxProp = 'max="100"';
		minPre = str.cntMinPre;
		post = str.gamesPercPost;
	}
	else if (policy.rounds)
	{
		if (isSet(policy.rounds.max))
			minMaxProp = ' max="' + policy.rounds.max + '"';
		if (isSet(policy.rounds.min))
		{
			maxMinProp = ' min="' + policy.rounds.min + '"';
			maxPre = str.cntMaxPre1;
		}
		else
		{
			maxPre = str.cntMaxPre2;
		}
		minPre = str.cntMinPre;
		post = str.roundsPost;
	}
	else if (policy.roundsPerc)
	{
		if (isSet(policy.roundsPerc.max))
			minMaxProp = ' max="' + policy.roundsPerc.max + '"';
		if (isSet(policy.roundsPerc.min))
		{
			maxMinProp = ' min="' + policy.roundsPerc.min + '"';
			maxPre = str.cntMaxPre1;
		}
		else
		{
			maxPre = str.cntMaxPre2;
		}
		maxMaxProp = 'max="100"';
		minPre = str.cntMinPre;
		post = str.roundsPercPost;
	}
	else if (policy.winPerc)
	{
		if (isSet(policy.winPerc.max))
			minMaxProp = ' max="' + policy.winPerc.max + '"';
		if (isSet(policy.winPerc.min))
		{
			maxMinProp = ' min="' + policy.winPerc.min + '"';
			maxPre = str.rateMaxPre1;
		}
		else
		{
			maxPre = str.rateMaxPre2;
		}
		maxMaxProp = 'max="100"';
		minPre = str.rateMinPre;
		post = str.winPercPost;
	}
	
	html += '<p><input type="checkbox" class="toggle" id="policy-cond-min-def-' + policyNum + '" onclick="onMinClick(' + policyNum + ')"' + (minChecked ? ' checked' : '') + '><label for="policy-cond-min-def-' + policyNum + '"> ' + str.condMin + '</label><br>';
	html += '<input type="checkbox" class="toggle" id="policy-cond-max-def-' + policyNum + '" onclick="onMaxClick(' + policyNum + ')"' + (maxChecked ? ' checked' : '') + '><label for="policy-cond-max-def-' + policyNum + '"> ' + str.condMax + '</label></p>';
	
	html += '<p><table class="transp">';
	if (minChecked)
	{
		html += '<tr><td><label for="policy-cond-min-' + policyNum + '">' + minPre + '&nbsp;</label></td><td><input type="number"' + minMinProp + minMaxProp + ' style="width: 35px;" id="policy-cond-min-' + policyNum + '" value="' + min + '" onchange="onCondMinChange(' + policyNum + ')">' + post + '</td></tr>';
	}
	if (maxChecked)
	{
		html += '<tr><td><label for="policy-cond-max-' + policyNum + '">' + maxPre + '&nbsp;</label></td><td><input type="number"' + maxMinProp + maxMaxProp + ' style="width: 35px;" id="policy-cond-max-' + policyNum + '" value="' + max + '" onchange="onCondMaxChange(' + policyNum + ')">' + post + '</td></tr>';
	}
	html += '</table></p>';
	return html;
}

function onMultiplyInterpClicked(policyNum)
{
	var policy = _data.normalizer.policies[policyNum];
	if ($("#policy-multiply-interp-" + policyNum).attr("checked"))
	{
		if (!policy.multiply)
		{
			policy.multiply = { val: 1 }
		}
		policy.multiply.max = policy.multiply.val + 0.4;
	}
	else if (policy.multiply.val == 1)
	{
		delete policy.multiply;
	}
	else
	{
		delete policy.multiply.max;
	}
    refreshNormalizerEditor(true);
}

function onPolicyMultiplyValChanged(policyNum)
{
	var policy = _data.normalizer.policies[policyNum];
	var val = parseFloat($("#policy-multiply-val-" + policyNum).val());
	if (!policy.multiply)
	{
		policy.multiply = {};
	}
	policy.multiply.val = val;
	$('#policy-multiply-max-' + policyNum).prop('min', val);
	dirty(true);
}

function onPolicyMultiplyMaxChanged(policyNum)
{
	var policy = _data.normalizer.policies[policyNum];
	var max = parseFloat($("#policy-multiply-max-" + policyNum).val());
	policy.multiply.max = max;
	$('#policy-multiply-val-' + policyNum).prop('max', max);
	dirty(true);
}

function onPolicyAvTypeChange(policyNum)
{
	var policy = _data.normalizer.policies[policyNum];
	var obj = policy.gameAv ? policy.gameAv : policy.roundAv;
	delete obj.add;
	delete obj.min;
	switch ($('#policy-av-type-' + policyNum).val())
	{
		case '1':
			obj.add = 1;
			break;
		case '2':
			obj.min = 10;
			break;
		case '3':
			obj.minPercOfMax = 10;
			break;
	}
    refreshNormalizerEditor(true);
}

function onPolicyAvValueChange(policyNum)
{
	var p = _data.normalizer.policies[policyNum];
	var v = parseInt($('#policy-av-val-' + policyNum).val());
	if (p.roundAv)
	{
		if (p.roundAv.min)
			p.roundAv.min = v;
		else
			p.roundAv.add = v;
	}
	else
	{
		if (!p.gameAv)
			p.gameAv = {};
		if (p.gameAv.min)
			p.gameAv.min = v;
		else if (p.gameAv.minPercOfMax)
			p.gameAv.minPercOfMax = v;
		else
			p.gameAv.add = v;
	}
    dirty(true);
}

function getRuleHtml(policyNum)
{
	var policy = _data.normalizer.policies[policyNum];
	var str = _data.strings;
	var html = '';
	if (policy.gameAv)
	{
		var avType = 0;
		if (isSet(policy.gameAv.add))
		{
			avType = 1;
		}
		else if (isSet(policy.gameAv.min))
		{
			avType = 2;
		}
		else if (isSet(policy.gameAv.minPercOfMax))
		{
			avType = 3;
		}
		html += '<p><select id="policy-av-type-' + policyNum + '" onchange="onPolicyAvTypeChange(' + policyNum + ')">';
		html += '<option value="0"' + (avType == 0 ? ' selected' : '') + '>' + str.avTypeNothing + '</option>'; 
		html += '<option value="1"' + (avType == 1 ? ' selected' : '') + '>' + str.avGamesTypeAdd + '</option>'; 
		html += '<option value="2"' + (avType == 2 ? ' selected' : '') + '>' + str.avGamesTypeMin + '</option>'; 
		html += '<option value="3"' + (avType == 3 ? ' selected' : '') + '>' + str.avGamesTypeMinPercOfMax + '</option>'; 
		html += '</select></p>';
		
		switch (avType)
		{
			case 0:
				html += '<p>' + str.avGamesNone + '</p>';
				break;
			case 1:
				html += '<p><label for="policy-av-val-' + policyNum + '">' + str.avGamesAdd + ':</label> <input type="number" style="width: 35px;" min="1" id="policy-av-val-' + policyNum + '" onchange="onPolicyAvValueChange(' + policyNum + ')" value="' + policy.gameAv.add + '"></p>';
				break;
			case 2:
				html += '<p><label for="policy-av-val-' + policyNum + '">' + str.avGamesMin + ':</label> <input type="number" style="width: 35px;" min="1" id="policy-av-val-' + policyNum + '" onchange="onPolicyAvValueChange(' + policyNum + ')" value="' + policy.gameAv.min + '"></p>';
				break;
			case 3:
				html += '<p><label for="policy-av-val-' + policyNum + '">' + str.avGamesMinPercOfMax + ':</label> <input type="number" style="width: 35px;" min="1" max="100" id="policy-av-val-' + policyNum + '" onchange="onPolicyAvValueChange(' + policyNum + ')" value="' + policy.gameAv.minPercOfMax + '"> %</p>';
				break;
		}
	}
	else if (policy.roundAv)
	{
		var avType = 0;
		if (isSet(policy.roundAv.add))
		{
			avType = 1;
		}
		else if (isSet(policy.roundAv.min))
		{
			avType = 2;
		}
		html += '<p><select id="policy-av-type-' + policyNum + '" onchange="onPolicyAvTypeChange(' + policyNum + ')">';
		html += '<option value="0"' + (avType == 0 ? ' selected' : '') + '>' + str.avTypeNothing + '</option>'; 
		html += '<option value="1"' + (avType == 1 ? ' selected' : '') + '>' + str.avRoundsTypeAdd + '</option>'; 
		html += '<option value="2"' + (avType == 2 ? ' selected' : '') + '>' + str.avRoundsTypeMin + '</option>'; 
		html += '</select></p>';
		
		switch (avType)
		{
			case 0:
				html += '<p>' + str.avRoundsNone + '</p>';
				break;
			case 1:
				html += '<p><label for="policy-av-val-' + policyNum + '">' + str.avRoundsAdd + ':</label> <input type="number" style="width: 35px;" min="1" id="policy-av-val-' + policyNum + '" onchange="onPolicyAvValueChange(' + policyNum + ')" value="' + policy.roundAv.add + '"></p>';
				break;
			case 2:
				html += '<p><label for="policy-av-val-' + policyNum + '">' + str.avRoundsMin + ':</label> <input type="number" style="width: 35px;" min="1" id="policy-av-val-' + policyNum + '" onchange="onPolicyAvValueChange(' + policyNum + ')" value="' + policy.roundAv.min + '"></p>';
				break;
		}
	}
	else if (policy.byWinRate)
	{
	}
	else
	{
		var val = 1;
		var max = -1;
		if (policy.multiply)
		{
			if (isSet(policy.multiply.val))
			{
				val = policy.multiply.val;
			}   
			if (isSet(policy.multiply.max))
			{
				max = policy.multiply.max;
			}
		}
		
		html += '<p><label><input type="checkbox" class="toggle" id="policy-multiply-interp-' + policyNum + '" onclick="onMultiplyInterpClicked(' + policyNum + ')';
		if (max >= 0)
		{
			html += '" checked> '  + str.multiplyInterp + '</label></p>';
			html += '<p><table class="transp"><tr><td><label for="policy-multiply-val-' + policyNum + '">' + str.multiplyMin + '&nbsp;</label></td><td><input id="policy-multiply-val-' + policyNum + '" type="number" style="width: 40px;" min="0" max="' + max + '" step="0.1" value="' + val + '" onchange="onPolicyMultiplyValChanged(' + policyNum + ')"></td></tr>';
			html += '<tr><td><label for="policy-multiply-max-' + policyNum + '">' + str.multiplyMax + '&nbsp;</label></td><td><input id="policy-multiply-max-' + policyNum + '" type="number" style="width: 40px;" min="' + val + '" step="0.1" value="' + max + '" onchange="onPolicyMultiplyMaxChanged(' + policyNum + ')"></td></tr></table></p>';
		}
		else
		{
			html += '"> '  + str.multiplyInterp + '</label></p>';
			html += '<p><label for="policy-multiply-val-' + policyNum + '">' + str.multiplyVal + '</label> <input id="policy-multiply-val-' + policyNum + '" type="number" style="width: 40px;" min="0" step="0.1" value="' + val + '" onchange="onPolicyMultiplyValChanged(' + policyNum + ')"></p>';
		}
	}
	return html;
}

function onNormalizerRuleChange(policyNum)
{
	var policy = _data.normalizer.policies[policyNum];
	delete policy.multiply;
	delete policy.gameAv;
	delete policy.roundAv;
	delete policy.byWinRate;
	switch ($('#normalizer-policy-rule-' + policyNum).val())
	{
		case '1':
			policy.gameAv = {};
			break;
		case '2':
			policy.roundAv = {};
			break;
		case '3':
			policy.byWinRate = {};
			break;
	}
	refreshNormalizerEditor(true);
}

function getCondHelp(policyNum)
{
	var policy = _data.normalizer.policies[policyNum];
	var str = _data.strings;
	var help = '';
	if (policy.gamesPerc)
	{
		return str.gamesPercHelp;
	}
	else if (policy.roundsPerc)
	{
		return str.roundsPercHelp;
	}
	return '';
}

function getRuleHelp(policyNum)
{
	var policy = _data.normalizer.policies[policyNum];
	var str = _data.strings;
	if (policy.gameAv)
	{
		if (isSet(policy.gameAv.add))
		{
			return str.avGamesTypeAddHelp;
		}
		if (isSet(policy.gameAv.min))
		{
			return str.avGamesTypeMinHelp;
		}
		if (isSet(policy.gameAv.minPercOfMax))
		{
			return str.avGamesTypeMinPercOfMaxHelp;
		}
		return str.avGamesTypeNothingHelp;
	}
	else if (policy.roundAv)
	{
		if (isSet(policy.roundAv.add))
		{
			return str.avRoundsTypeAddHelp;
		}
		if (isSet(policy.roundAv.min))
		{
			return str.avRoundsTypeMinHelp;
		}
		return str.avRoundsTypeNothingHelp;
	}
	else if (policy.byWinRate)
	{
		return str.winRateHelp;
	}
	else
	{
		var max = -1;
		if (policy.multiply)
		{
			if (isSet(policy.multiply.max))
			{
				max = policy.multiply.max;
			}
		}
		
		if (max >= 0)
		{
			return str.multiplyInterpHelp;
		}
	}
	return '';
}

//--------------------------------------------------------------------------------------
// maxGames - how many of a player's best games count in a tournament; absent means all of them
//--------------------------------------------------------------------------------------
var _lastMaxGames = 20;

function maxGamesToggle()
{
	if ($("#normalizer-limit-games").attr('checked'))
	{
		_data.normalizer.maxGames = _lastMaxGames;
	}
	else
	{
		// Absent, not zero: absent is what counts every game.
		delete _data.normalizer.maxGames;
	}
	refreshNormalizerEditor(true);
}

function maxGamesChange()
{
	var value = parseInt($("#normalizer-max-games").val());
	if (isNaN(value) || value < 1)
	{
		value = 1;
	}
	_data.normalizer.maxGames = _lastMaxGames = value;
	dirty(true);
}

// One line either way, saying what actually happens: with the box clear every game counts and no
// number is shown at all.
function maxGamesHtml()
{
	var str = _data.strings;
	var limited = typeof _data.normalizer.maxGames != "undefined";
	var html = '<tr class="darker"><td colspan="3"><b>' + str.maxGames + '</b></td></tr>';
	html += '<tr><td colspan="3"><label><input type="checkbox" class="toggle" id="normalizer-limit-games" onclick="maxGamesToggle()"' + (limited ? ' checked' : '') + '> ';
	if (limited)
	{
		html += str.countBestGames + '</label>' +
			' <input type="number" min="1" step="1" style="width: 60px; vertical-align: middle;" id="normalizer-max-games"' +
			' value="' + _data.normalizer.maxGames + '" oninput="maxGamesChange()"> ' + str.countBestGamesPost;
	}
	else
	{
		html += str.allGames + '</label>';
	}
	return html + '</td></tr>';
}

// The version picker next to the name. Any version of the system can be opened; switching is a
// page load, which the page does in selectVersion() - that is where there are labels to ask
// about unsaved edits with. Newest first, because that is the one usually wanted.
function versionSelectHtml()
{
	var html = '<select id="system-version" onchange="selectVersion(this.value)">';
	for (var i = _data.versions.length - 1; i >= 0; --i)
	{
		var version = _data.versions[i];
		html += '<option value="' + version + '"' + (version == _data.version ? ' selected' : '') + '>' + version + '</option>';
	}
	return html + '</select>';
}

function refreshNormalizerEditor(isDirty)
{
	var norm = _data.normalizer;
	var str = _data.strings;
	
    var html = '<table width="100%" class="bordered light">';
	if (_data.name)
	{
		// A default system is called by the name of its owner, which is not edited here.
		var name = $('<div>').text(_data.name).html();
		html += '<tr class="dark"><td colspan="3">';
		if (_data.nameFixed)
		{
			html += str.name + ': <b>' + name + '</b> <label for="system-version">' + str.version + ':</label> ';
		}
		else
		{
			// form-name is the main field of the name control (Names::show_control).
			html += '<label for="form-name">' + str.name + ':</label> <span id="system-name-slot"></span> <label for="system-version">' + str.version + ':</label> ';
		}
		html += versionSelectHtml() + '</td></tr>';
	}

	html += maxGamesHtml();
	html += '<tr class="darker"><td width="32" align="center"><button class="icon" title="' + str.policyAdd + '" onclick="createPolicy()">' + siteIcon('plus') + '</button></td>';
	html += '<td colspan="2">' + str.policies + '</td></tr>';
	if (norm.policies)
	{
		for (var i = 0; i < norm.policies.length; ++i)
		{
			var policy = norm.policies[i];
			var condName = getPolicyCondName(policy);

			html += '<tr style="border-bottom: none;"><td valign="top" rowspan="2"><button class="icon" title="' + str.policyDel + '" onclick="deletePolicy(' + i + ')">' + siteIcon('trash') + '</button><td width="400" valign="top">';
			html += '<p><select id="policy-cond-' + i + '" onchange="onPolicyConditionChange(' + i + ')">';
			html += '<option value=""' + (condName == null ? ' selected' : '') + '>' + str.condAll + '</option>';
			html += '<option value="games"' + (condName == 'games' ? ' selected' : '') + '>' + str.condGames + '</option>';
			html += '<option value="gamesPerc"' + (condName == 'gamesPerc' ? ' selected' : '') + '>' + str.condGamesPerc + '</option>';
			html += '<option value="rounds"' + (condName == 'rounds' ? ' selected' : '') + '>' + str.condEvents + '</option>';
			html += '<option value="roundsPerc"' + (condName == 'roundsPerc' ? ' selected' : '') + '>' + str.condEventsPerc + '</option>';
			html += '<option value="winPerc"' + (condName == 'winPerc' ? ' selected' : '') + '>' + str.condwinPerc + '</option>';
			html += '</select></p>';
			
			if (condName != null)
			{
				html += getCondHtml(i, policy[condName].min, policy[condName].max, 0);
			}
			
			html += '</td><td valign="top">';
			
			html += '<p><select id="normalizer-policy-rule-' + i + '" onchange="onNormalizerRuleChange(' + i + ')">';
			html += '<option value="0"' + (policy.multiply ? ' selected' : '') + '>' + str.ruleMultiply + '</option>';
			html += '<option value="1"' + (policy.gameAv ? ' selected' : '') + '>' + str.ruleAverage + '</option>';
			html += '<option value="2"' + (policy.roundAv ? ' selected' : '') + '>' + str.ruleAvPerRound + '</option>';
			html += '<option value="3"' + (policy.byWinRate ? ' selected' : '') + '>' + str.ruleWinPerc + '</option>';
			html += '</select></p>';
			html += getRuleHtml(i);
			
			html += '</td></tr>';
			
			var condHelp = getCondHelp(i);
			if (condHelp)
				condHelp = '* ' + condHelp;
			var ruleHelp = getRuleHelp(i);
			if (ruleHelp)
				ruleHelp = '* ' + ruleHelp;
			html += '<tr class="dark" style="border-top: none;"><td>' + condHelp + '</td><td>' + ruleHelp + '</td></tr>';
		}
	}
	
    html += '</table>';
    
    // The name of a system that is not a default one is edited in the name control of the page (Names::show_control,
    // languages and all), drawn in #system-name-box. The editor gives it its place in the row of the name and keeps it
    // across redrawing - redrawing would destroy it, so it is taken out first and put back after.
    var nameBox = $('#system-name-box').detach();
    $("#normalizer-editor").html(html);
    $('#system-name-slot').replaceWith(nameBox);
    dirty(isDirty);
}

function initNormalizerEditor(data, onChangeData)
{
    _data = data;
	_onChangeData = onChangeData;
	if (typeof _data.normalizer.maxGames != "undefined")
	{
		_lastMaxGames = _data.normalizer.maxGames;
	}
    refreshNormalizerEditor();
}
