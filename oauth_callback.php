<?php

// Google or Facebook send the browser back here after the person has logged in with them.
// The code they bring is exchanged for the person's email, and the browser goes back to the page
// the person logged in from - moving on keeps a reload from offering the same code twice:
// - one account has the email: the person is logged in to it;
// - several or none: the page opens a dialog to choose one of them or to make a new one
//   (form/oauth_account.php, opened by PageBase).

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
		if (oauth_account_count($identity->email) == 1)
		{
			list ($user_id) = Db::record(get_label('user'), 'SELECT id FROM users WHERE email = ?', $identity->email);
			login($user_id, 1); // login() empties the session
			db_log(LOG_OBJECT_LOGIN, 'logged in with ' . $identity->provider, NULL, $user_id);
			throw new RedirectExc($request->ret);
		}

		$identity->ret = $request->ret;
		$identity->ask = true; // the next page asks, once - see PageBase::_js()
		$_SESSION['oauth_identity'] = $identity;
		throw new RedirectExc($request->ret);
	}
}

$page = new Page();
$page->run(get_label('Login'));

?>
