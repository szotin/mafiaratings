<?php

// Google or Facebook send the browser back here after the person has logged in with them.
// The code they bring is exchanged for the person's email, and oauth_finish.php goes on from there:
// moving on to another page keeps a reload from offering the same code twice.

require_once 'include/page_base.php';
require_once 'include/oauth.php';

class Page extends PageBase
{
	protected function prepare()
	{
		if (!isset($_SESSION['oauth_request']))
		{
			throw new RedirectExc('index.php');
		}
		$request = $_SESSION['oauth_request'];
		unset($_SESSION['oauth_request']);

		if (isset($_REQUEST['error']))
		{
			// The person said no to the provider, or closed its page.
			throw new RedirectExc($request->ret);
		}

		if (!isset($_REQUEST['state']) || !is_string($_REQUEST['state']) || !hash_equals($request->state, $_REQUEST['state']) || $request->time + OAUTH_IDENTITY_LIFETIME < time())
		{
			db_log(LOG_OBJECT_LOGIN, 'oauth state mismatch');
			throw new Exc(get_label('Login attempt failed'));
		}
		if (!isset($_REQUEST['code']) || !is_string($_REQUEST['code']))
		{
			throw new Exc(get_label('Login attempt failed'));
		}

		$identity = oauth_identity($request->provider, $_REQUEST['code'], $request->verifier);
		$identity->ret = $request->ret;
		$_SESSION['oauth_identity'] = $identity;
		throw new RedirectExc('oauth_finish.php');
	}
}

$page = new Page();
$page->run(get_label('Login'));

?>
