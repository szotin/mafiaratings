//------------------------------------------------------------------------------------------
// helpers
//------------------------------------------------------------------------------------------
function isSet(v)
{
	return typeof v != "undefined"
}

function isBool(v)
{
	return typeof v == "boolean";
}

function isNumber(v)
{
	return typeof v == "number";
}

function isString(v)
{
	return typeof v == "string";
}

function isObject(v)
{
	return typeof v == "object";
}

function isFunction(v)
{
	return typeof v === "function";
}

function isArray(v)
{
	return Array.isArray(v);
}

// A line icon of the site by its name, for a button a script draws. The page hands the drawings over
// in siteIcons - see _js() in include/page_base.php, which says which ones there are.
function siteIcon(name)
{
	return (typeof siteIcons != 'undefined' && siteIcons[name]) ? siteIcons[name] : '';
}

//------------------------------------------------------------------------------------------
// localization
//------------------------------------------------------------------------------------------
function l()
{
	if (arguments.length == 0)
	{
		return _l["UnknownError"];
	}
	
	let result = _l[arguments[0]];
	if (!isSet(result))
	{
		return _l["UnknownError"];
	}
	
	for (let i = 1; i < arguments.length; ++i)
	{
		result = result.replace(new RegExp('\\{' + i + '\\}', 'g'), arguments[i]);
	}
	return result;
} // l()

function handleError(e)
{
	if (isSet(e.stack))
		console.log(e.stack);
	dlg.error(e);
} // handleError(e)

var dlg = new function()
{
	var _lastId = 0;
	
	// kind - what the dialog is: "error", "warning", "info", "confirm" or "form". It becomes the class
	// dlg-<kind> of the dialog, which gives it its look.
	this.custom = function(text, title, width, buttons, onClose, kind)
	{
		let parentElem = $("#dlg");
		let id = 'dlg' + _lastId;
		++_lastId;

		if (!isNumber(width))
		{
			width = parseInt(width);
			if (isNaN(width) || width <= 0)
			{
				width = 500;
			}
		}
		// never wider than the screen, nor taller: what does not fit scrolls inside the dialog
		width = Math.min(width, $(window).width() - 16);

		parentElem.append('<div id="' + id + '" title="' + title + '">' + text + '</div>');
		let elem = $('#' + id);
		//elem.html(text);
		let result = elem.dialog(
		{
			modal: true,
			resizable: false,
			hide: {effect: 'fade', duration: 150},
			show: {effect: 'fade', duration: 150},
			'width': width,
			dialogClass: isString(kind) ? 'dlg-' + kind : '',
			close: function()
			{
				if (isSet(onClose))
					onClose();
				elem.remove();
				--_lastId;
			},
			'buttons': buttons
		});

		// Enter presses the first button of the dialog - its Ok, Yes or Close. Not where Enter has a
		// job of its own: a new line in a text area, the button or the link it is on, the hint picked
		// in an open list of hints - or anything else that has already taken the key.
		elem.closest('.ui-dialog').on('keydown', function(e)
		{
			if (e.which != 13 || e.shiftKey || e.ctrlKey || e.altKey || e.metaKey || e.isDefaultPrevented())
			{
				return;
			}
			let tag = e.target.tagName;
			if (tag == 'TEXTAREA' || tag == 'BUTTON' || tag == 'A' || e.target.isContentEditable)
			{
				return;
			}
			if ($('.ui-autocomplete:visible').length > 0)
			{
				return;
			}
			let first = $(this).find('.ui-dialog-buttonpane button').first();
			// A button that must not be pressed by a key meant for something else - the Stop of a
			// long run - says so with data-no-enter.
			if (first.length > 0 && !first.is('[data-no-enter]'))
			{
				e.preventDefault();
				first.trigger('click');
			}
		});
		return result;
	}
	
	this.onScreen = function()
	{
		return _lastId > 0;
	}

	this.curId = function()
	{
		return _lastId - 1;
	}

	this.close = function(dlgId)
	{
		if (!isSet(dlgId))
		{
			dlgId = _lastId - 1;
		}
		if (dlgId >= 0)
		{
			$("#dlg" + dlgId).dialog("close");
		}
	}

	this.error = function(text, title, width, onClose)
	{
		if (!isString(title))
		{
			title = l("Error");
		}
		return dlg.custom(text, title, width, 
		{
			ok: { id:"dlg-ok", text: l("Ok"), click: function() { $(this).dialog("close"); } }
		}, onClose, "error");
	}

	this.warning = function(text, title, width, onClose)
	{
		if (!isString(title))
		{
			title = l("Attention");
		}
		return dlg.custom(text, title, width, 
		{
			ok: { id:"dlg-ok", text: l("Ok"), click: function() { $(this).dialog("close"); } }
		}, onClose, "warning");
	}

	this.info = function(text, title, width, onClose)
	{
		if (!isString(title))
		{
			title = l("Information");
		}
		return dlg.custom(text, title, width, 
		{
			ok: { id:"dlg-ok", text: l("Close"), click: function() { $(this).dialog("close"); } }
		}, onClose, "info");
	}

	this.yesNo = function(text, title, width, onYes, onNo)
	{
		if (!isString(title))
		{
			title = l("Attention");
		}
		return dlg.custom(text, title, width, 
		{
			yes: { id:"dlg-yes", text: l("Yes"), click: function() { $(this).dialog("close"); if (isSet(onYes)) onYes(); } },
			no: { id:"dlg-no", text: l("No"), click: function() { $(this).dialog("close"); if (isSet(onNo)) onNo(); } }
		}, undefined, "confirm");
	}

	this.okCancel = function(text, title, width, onOk, onCancel)
	{
		if (!isString(title))
		{
			title = l("Attention");
		}
		return dlg.custom(text, title, width, 
		{
			ok: { id:"dlg-ok", text: l("Ok"), click: function() { $(this).dialog("close"); if (isSet(onOk)) onOk(); } },
			cancel: { id:"dlg-cancel", text: l("Cancel"), click: function() { $(this).dialog("close"); if (isSet(onCancel)) onCancel(); } }
		}, undefined, "confirm");
	}
	
	this.page = function(formPage, width)
	{
		let id = null;
		function formLoaded(text, title)
		{
			id = '#dlg' + _lastId;
			dlg.custom(text, title, width, 
			{
				ok: { id:"dlg-ok", text: l("Ok"), click: function() { $(this).dialog("close"); } }
			});
		}
		
		if (!isNumber(width))
		{
			width = parseInt(width);
			if (isNaN(width) || width <= 0)
			{
				width = 800;
			}
		}
		html.get(formPage, formLoaded);
	}
	
	// yesNo: the form asks a question ("Do you want to send...?") - its buttons say Yes and No
	// rather than Ok and Cancel. They keep their ids, which the forms use to switch them off.
	this.form = function(formPage, onSuccess, width, onCancel, yesNo)
	{
		let id = null;
		function formCommited(obj)
		{
			if (id != null)
			{
				$(id).dialog("close");
			}
			if (isSet(onSuccess))
			{
				onSuccess(obj);
			}
		}
		
		function formCanceled()
		{
			$(this).dialog("close"); 
			if (isSet(onCancel))
			{
				onCancel(); 
			}
		}
		
		function formLoaded(text, title)
		{
			id = '#dlg' + _lastId;
			dlg.custom(text, title, width, 
			{
				ok: { id:"dlg-ok", text: l(yesNo ? "Yes" : "Ok"), click: function() { commit(formCommited); } },
				cancel: { id:"dlg-cancel", text: l(yesNo ? "No" : "Cancel"), click: formCanceled }
			}, undefined, "form");
		}
		
		if (!isNumber(width))
		{
			width = parseInt(width);
			if (isNaN(width) || width <= 0)
			{
				width = 800;
			}
		}
		html.get(formPage, formLoaded);
	}
	
	
	this.infoForm = function(formPage, width)
	{
		let id = null;
		function formLoaded(text, title)
		{
			id = '#dlg' + _lastId;
			dlg.custom(text, title, width, 
			{
				ok: { id:"dlg-ok", text: l("Close"), click: function() { $(this).dialog("close"); } }
			});
		}
		
		if (!isNumber(width))
		{
			width = parseInt(width);
			if (isNaN(width) || width <= 0)
			{
				width = 800;
			}
		}
		html.get(formPage, formLoaded);
	}
	
} // dlg

var dialogWaiter = new function()
{
	var counter = 0;

	// returning false cancels the operation
	this.start = function()
	{
		++counter;
		setTimeout(function() { if (counter > 0) $("#loading").show(); }, 500);
		return true;
	}
	
	this.success = function()
	{
		if (--counter <= 0)
		{
			counter = 0;
			$("#loading").hide();
		}
	}
	
	this.error = function(message, onError, data)
	{
		if (--counter <= 0)
		{
			counter = 0;
			$("#loading").hide();
		}
		
		let noDialog = false;
		if (isFunction(onError))
		{
			if (isSet(data))
			{
				try
				{
					data = jQuery.parseJSON(data);
				}
				catch (e)
				{
					console.log('Error parsing response data');
				}				
			}
			noDialog = onError(message, data);
		}
		
		if (!noDialog)
		{
			dlg.error(message);
		}
	}
	
	this.info = function(message, title, onClose)
	{
		dlg.info(message, title, null, onClose);
	}
	
//	this.connected = function(c) { console.log((c?'connected to ':'disconnected from ') + http.host()); }
	this.connected = function(c) {}
} // dialogWaiter

var silentWaiter = new function()
{
	this.start = function() { return true; }
	this.success = function() {}
	this.error = function(message) { console.log(message); }
	this.info = function(message, title, onClose) { onClose(); }
	this.connected = function(c) {}
} // silentWaiter

var http = new function()
{
	var _waiter = dialogWaiter;
	var _host = '';
	var _connected = false;
	
	this.connected = function(c, w)
	{
		let _c = _connected;
		if (isBool(c) && _connected != c)
		{
			_connected = c;
			// A waiter that does not care to be told is not made to listen. This is called from
			// inside the handlers of post() and upload(), above the line that ends the request,
			// so a waiter without the method used to throw there and leave the request looking
			// as though it had never come back - see statusWaiter in game.js, which is the one
			// it happened to.
			let told = isObject(w) ? w : _waiter;
			if (isFunction(told.connected))
			{
				told.connected(c);
			}
		}
		return _c;
	}
	
	this.waiter = function(w)
	{
		let _w = _waiter;
		if (isObject(w))
		{
			_waiter = w;
		}
		return _w;
	}
	
	this.host = function(host)
	{
		let h = _host;
		if (isString(host) && host != _host)
		{
			_host = host;
			http.connected(false);
		}
		return h;
	}
	
	this.errorMsg = function(response, page)
	{
		console.log(response);
		if (isSet(response.responseText) && response.responseText.length > 0)
		{
			return response.responseText;
		}
		if (isSet(response.statusText) && response.statusText.length > 0)
		{
			return response.statusText;
		}
		return l('URLNotFound', page);
	}

	// timeout, where it is given, is how long the request may be out before it is given up on,
	// in milliseconds. Without one a request that never comes back never comes back: the two
	// handlers below are the only thing that ends it, and nothing else is watching. A caller
	// that counts the requests it has out - see statusWaiter in game.js, which will not begin a
	// second save while the first is still gone - then waits for ever. jQuery breaks a request
	// off when its time is up and calls the error handler, so the count comes back down and the
	// next request goes out.
	this.post = function(page, params, onSuccess, onError, timeout)
	{
		let w = _waiter;
		page = _host + page;
		if (w.start())
		{
			//setTimeout(function() {
			let request = { url: page, type: 'POST', data: params };
			if (timeout > 0)
			{
				request.timeout = timeout;
			}
			$.ajax(request).success(function(data, textStatus, response)
			{
				http.connected(true, w);
				let error = onSuccess(response.responseText);
				if (isString(error) && error.length > 0)
				{
					console.log(error);
					w.error(error, onError, response.responseText);
				}
				else
				{
					w.success();
				}
			}).error(function(response)
			{
				http.connected(false, w);
				let msg = http.errorMsg(response, page);
				console.log(msg);
				w.error(msg, onError, response.responseText);
			});
			//}, 3000);
		}
	}
	
	this.upload = function(page, params, maxSize, onSuccess, onError, onProgress)
	{
		let w = _waiter;
		page = _host + page;
		if (w.start())
		{
			let request = new XMLHttpRequest();
			let formData = new FormData();
			
			for (let param in params)
			{
				let value = params[param];
				if (maxSize && value.size && maxSize < value.size)
				{
					w.error(l('FileTooBig', value.name, maxSize), onError);
					return;
				}
				formData.append(param, value);
			}
			
			if (onProgress)
			{
				request.addEventListener('progress', onProgress, false);
				if (request.upload)
				{
					request.upload.onprogress = onProgress;
				}
			}
			
			request.onreadystatechange = function(e) 
			{
				if (this.readyState == 4) 
				{
					if (this.status >= 200 && this.status < 300)
					{
						if (onSuccess)
						{
							let error = onSuccess(request.response);
							if (isString(error) && error.length > 0)
							{
								console.log(error);
								w.error(error, onError);
							}
							else
							{
								w.success();
							}
						}
					}
					else
					{
						w.error(request.response, onError);
					}
				}
			};
			
			request.open("POST", page);
			request.send(formData);
		}
	}
	
	this.get = function(page, onSuccess, onError)
	{
		let w = _waiter;
		page = _host + page;
		if (w.start())
		{
			//setTimeout(function() {
			$.get(page).success(function(data, textStatus, response)
			{
				http.connected(true, w);
				let error = onSuccess(response.responseText);
				if (isString(error) && error.length > 0)
				{
					console.log(error);
					w.error(error, onError, response.responseText);
				}
				else
				{
					w.success();
				}
			}).error(function(response)
			{
				http.connected(false, w);
				let msg = http.errorMsg(response, page);
				console.log(msg);
				w.error(msg, onError, response.responseText);
			});
			//}, 3000);
		}
	}
} // http

var html = new function()
{
	function _success(text, onSuccess, onError)
	{
		let title = "";
		let pos = text.indexOf("<title=");
		
		if (pos >= 0)
		{
			pos += 7;
			let end = text.indexOf(">", pos);
			if (end > 0)
			{
				title = text.substring(pos, end);
			}
			else
			{
				title = text.substring(pos);
			}
		}
		
		if (text.indexOf("<ok>", text.length - 4) !== -1)
		{
			text = text.substring(0, text.length - 4);
			return onSuccess(text, title);
		}
		
		pos = text.lastIndexOf("<error=");
		if (pos >= 0)
		{
			pos += 7;
			let end = text.lastIndexOf(">");
			if (end > 0)
			{
				return text.substring(pos, end);
			}
			return text.substring(pos);
		}
		return text;
	}
	
	this.post = function(page, params, onSuccess, onError)
	{
		http.post(page, params, function(text) { return _success(text, onSuccess, onError); }, onError);
	}
	
	this.upload = function(page, params, maxSize, onSuccess, onError, onProgress)
	{
		http.upload(page, params, maxSize, function(text) { return _success(text, onSuccess, onError); }, onError, onProgress);
	}
	
	this.get = function(page, onSuccess, onError)
	{
		http.get(page, function(text) { return _success(text, onSuccess, onError); }, onError);
	}
} // html

function loginDialog(message, userName, onSuccess, onError)
{
	if (!isString(userName))
	{
		userName = "";
	}
	
	if (!onSuccess)
	{
		onSuccess = refr;
	}
	
	var html = '<p>' + message + '</p>' +
		'<table class="dialog_form" width="100%">' +
		'<tr><td width="140"><label for="lf-name">' + l('UserName') + ':</label></td><td><input id="lf-name" value="' + userName + '"></td></tr>' +
		'<tr><td><label for="lf-pwd">' + l('Password') + ':</label></td><td><input type="password" id="lf-pwd"></td></tr>' +
		'<tr><td colspan="2"><label><input type="checkbox" id="lf-rem" checked> ' + l('remember') +
		'</label></td></tr></table>';
	// Google/Facebook buttons, written into the page by PageBase; empty when the site has no keys for them.
	if (typeof oauthButtons == 'string' && oauthButtons.length > 0)
	{
		html += '<div class="oauth-btns">' + oauthButtons + '</div>';
	}
/*	if (userName != '')
	{
		html += '<script>$(function(){$("#lf-pwd").focus();});</script>';
	}*/
	
	dlg.okCancel(html, l('Login'), null, function()
	{
		login($('#lf-name').val(), $('#lf-pwd').val(), $('#lf-rem').attr('checked') ? 1 : 0, onSuccess, onError);
	}, onError);
}

var json = new function()
{
	// onSuccess, and after it the follow-up, when there is one.
	function _then(onSuccess, after)
	{
		if (!isSet(after))
		{
			return onSuccess;
		}
		return function(obj)
		{
			if (isSet(onSuccess))
			{
				onSuccess(obj);
			}
			after();
		};
	}

	function _success(text, onSuccess, onError, retry)
	{
		let result = null;
		try
		{
			let obj = jQuery.parseJSON(text);
			if (obj != null)
			{
				if (isSet(obj.login))
				{
					// Signed in, the request goes again, and once it has gone through the page is opened
					// again too: it is still drawn for the guest - the header, what they may do on it.
					loginDialog('', obj.login, function() { retry(refr); }, onError);
				}
				else if (isString(obj.error))
				{
					if (obj.error.length <= 0 && isString(obj.message))
					{
						result = obj.message;
					}
					else
					{
						result = obj.error;
					}
				}
				else if (isString(obj.message))
				{
					http.waiter().info(obj.message, obj.title, function() { if (isSet(onSuccess)) onSuccess(obj); });
				}
				else if (isSet(onSuccess))
				{
					onSuccess(obj);
				}
			}
			else if (isSet(onSuccess))
			{
				onSuccess(obj);
			}
		}
		catch (err)
		{
			console.log(text);
			if (isSet(err.stack))
				console.log(err.stack);
			result = '' + err;
		}
		return result;
	}
	
	this.post = function(page, params, onSuccess, onError, timeout)
	{
		http.post(page, params, function(text)
		{
			return _success(text, onSuccess, onError, function(after) { json.post(page, params, _then(onSuccess, after), onError, timeout); });
		}, onError, timeout);
	}
	
	this.upload = function(page, params, maxSize, onSuccess, onError, onProgress)
	{
		http.upload(page, params, maxSize, function(text)
		{
			return _success(text, onSuccess, onError, function(after) { json.upload(page, params, maxSize, _then(onSuccess, after), onError, onProgress); });
		}, onError, onProgress);
	}
	
	this.get = function(page, onSuccess, onError)
	{
		http.get(page, function(text)
		{
			return _success(text, onSuccess, onError, function(after) { json.get(page, _then(onSuccess, after), onError); });
		}, onError);
	}
} // json

function showMenuBar()
{
	let menubar = $("#menubar");
	if (menubar != null)
	{
//		setTimeout(function() {
		menubar.menubar({
			autoExpand: true,
			menuIcon: true,
			buttons: true,
			position: {
				within: $("#demo-frame").add(window).first()
			}
		});
		menubar.show();
//		}, 3000);
	}
} // showMenuBar()

function setUrlParam(url, key, value)
{
	let str = key;
	if (!isSet(value))
	{
		str = null;
	}
	else if (value != null)
	{
		if (isObject(value))
			str += '=' + encodeURI(JSON.stringify(value));
		else 
			str += '=' + encodeURI(value);
	}
	
	let beg = url.indexOf('?') + 1;
	if (beg <= 0)
	{
		if (str === null)
			return url;
		return url + '?' + str;
	}
	
	while (true)
	{
		let end = url.indexOf('&', beg);
		if (end < 0)
		{
			let s = url.substr(beg);
			let k = s;
			let epos = s.indexOf('=');
			if (epos >= 0)
				k = s.substr(0, epos);
			if (k == key)
			{
				if (str === null)
					return url.substr(0, beg - 1);
				return url.substr(0, beg) + str;
			}
			if (str === null)
				return url;
			return url + '&' + str;
		}
		else
		{
			let s = url.substr(beg, end - beg);
			let k = s;
			let epos = s.indexOf('=');
			if (epos >= 0)
				k = s.substr(0, epos);
			if (k == key)
			{
				if (str === null)
					return url.substr(0, beg) + url.substr(end + 1);
				return url.substr(0, beg) + str + url.substr(end);
			}
		}
		beg = end + 1;
	}
}

function setUrlParams(url, params)
{
	if (isObject(params))
		for (let key in params)
			url = setUrlParam(url, key, params[key]);
	return url;
}

function getUrlWithParams(url, params)
{
	if (isObject(url))
	{
		params = url;
		url = document.URL;
	}
	else if (!isString(url))
		url = document.URL;
	
	url = setUrlParams(url, params);
	
	let p = url.indexOf('#');
	if (p >= 0)
		url = url.substr(0, p);
	return url;
}

function goTo(url, params)
{
	let target = getUrlWithParams(url, params);
	if (target == window.location.href)
		window.location.reload();
	else
		window.location.replace(target);
}

function refr()
{
	window.location.reload();
}

function login(name, pwd, rem, onSuccess, onError)
{
	// json.post("api/ops/account.php",
	// {
		// op: "login"
		// , username: name
		// , password: pwd
		// , remember: rem
	// }, onSuccess, onError);
	
	json.post("api/ops/account.php", { op: "get_token" }, function(token_resp)
	{
		if (!isSet(rem)) rem = $('#header-remember').attr('checked') ? 1 : 0;
		if (!isSet(pwd)) pwd = $("#header-password").val();
		if (!isSet(name)) name = $("#header-username").val();
		if (!isSet(onSuccess)) onSuccess = refr;
		
		let token = token_resp.token;
		let rawProof = md5(pwd) + token + name;
		let secProof = md5(rawProof);
		json.post("api/ops/account.php",
		{
			op: "login"
			, username: name
			, proof: secProof
			, remember: rem
		}, onSuccess, onError);
	}, onError);
} // login(name, pwd, rem, onSuccess)

function logout()
{
	json.post("api/ops/account.php", { op: "logout" }, function() { window.location.replace("/"); });
} // logout()

function strToTimespan(str)
{
	let timespan = 0;
	let recordExpected = true;
	let number = 0;
	let lastUnit = 0;
	for (let pos = 0; pos < str.length; ++pos) 
	{
		let c = str.charAt(pos);
		if (recordExpected)
		{
			let n = parseInt(c);
			if (!isNaN(n))
			{
				number *= 10;
				number += n;
			}
			else
			{
				recordExpected = false;
				if (number <= 0)
				{
					return 0;
				}
				
				let currentUnit = 0;
				let multiplier = 1;
				switch (c)
				{
					case 'w':
						currentUnit = 1;
						multiplier = 60 * 60 * 24 * 7;
						break;
					case 'd':
						currentUnit = 2;
						multiplier = 60 * 60 * 24;
						break;
					case 'h':
						currentUnit = 3;
						multiplier = 60 * 60;
						break;
					case 'm':
						currentUnit = 4;
						multiplier = 60;
						break;
					case 's':
						currentUnit = 5;
						break;
				}
				
				if (lastUnit >= currentUnit)
				{
					return 0;
				}
				lastUnit = currentUnit;
				timespan += number * multiplier;
				number = 0;
			}
		}
		else if (c == ' ')
		{
			recordExpected = true;
			number = 0;
		}
		else
		{
			return 0;
		}
	}
	if (recordExpected)
	{
		return 0;
	}
	return timespan;
}

function timespanToStr(timespan)
{
	let items = [['w', 60 * 60 * 24 * 7], ['d', 60 * 60 * 24], ['h', 60 * 60], ['m', 60], ['s', 1]];
	let str = '';
	let separator = '';
	for (let i in items)
	{
		let item = items[i];
		if (timespan >= item[1])
		{
			let value = Math.floor(timespan / item[1]);
			str += separator + value + item[0];
			timespan -= value * item[1];
			separator = ' ';
		}
	}
	return str;
}

function strToDate(str)
{
	let date = new Date(str);
	date.setMinutes(date.getMinutes() + date.getTimezoneOffset());
	return date;
}

function dateToStr(date, withTime)
{
	function tz(val)
	{
		if (val < 10)
		{
			return "0" + val;
		}
		return val;
	}
	
	let result = 
		date.getFullYear() + "-" + 
		tz(date.getMonth() + 1) + "-" + 
		tz(date.getDate());
	if (isSet(withTime) && withTime)
	{
		result += " " + tz(date.getHours()) + ":" + tz(date.getMinutes());
	}
	return result;
}

// function printStackTrace() { console.log((new Error('stack trace')).stack); }

// Mirrors PHP get_label() but uses the first argument as the template string as-is (no label lookup).
// Example: parseLabel('Hi [1]! You scored [0] points!', 40, 'Vasya') => 'Hi Vasya! You scored 40 points!'
function parseLabel(label)
{
	if (arguments.length <= 1)
	{
		return label;
	}
	var args = arguments;
	var result = '';
	var end = 0;
	var beg;
	while ((beg = label.indexOf('[', end)) !== -1)
	{
		result += label.slice(end, beg);
		beg++;
		var close = label.indexOf(']', beg);
		if (close === -1)
		{
			result += label.slice(beg - 1);
			return result;
		}
		var index = label.slice(beg, close);
		if (/^\d+$/.test(index) && +index >= 0 && +index < args.length - 1)
		{
			result += args[+index + 1];
			end = close + 1;
		}
		else
		{
			result += '[';
			end = beg;
		}
	}
	result += label.slice(end);
	return result;
}
