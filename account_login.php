<?php

require_once 'include/account_page.php';

// The tab Sign-in of the settings of the account (include/account_page.php): the email - the way in, and the way back
// when the password is lost -, the password, and merging the other accounts with the same email. Each part is saved
// by its own button.
class Page extends AccountPageBase
{
	protected function show_body()
	{
		global $_profile;

		// A new address is not taken at once: a link goes to it, and the address changes when it is followed
		// (api/ops/user.php, edit) - the API says so itself.
		AccountPageBase::start_section(get_label('Email'));
		AccountPageBase::row(get_label('Email'), '<input id="form-email" type="email" value="' . htmlspecialchars($_profile->user_email, ENT_QUOTES, 'UTF-8') . '">', 'form-email');
		AccountPageBase::row('', '<span class="acc-note">' . get_label('A link is sent to the new address. The email changes when you follow it.') . '</span>');
		AccountPageBase::end_section('<button onclick="changeEmail()">' . get_label('Change email') . '</button>');

		// An account that has never had a password - made by signing in with Google, or by a manager - sets one
		// without the old one: there is none to ask for (api/ops/user.php, edit, with pwd1).
		$no_password = ($_profile->user_flags & USER_FLAG_NO_PASSWORD) != 0;
		AccountPageBase::start_section(get_label('Password'));
		if ($no_password)
		{
			AccountPageBase::row('', '<span class="acc-note">' . get_label('Your account has no password yet: you sign in with Google or by a link sent to your email. Set one to sign in with it as well.') . '</span>');
		}
		else
		{
			AccountPageBase::row(get_label('Enter old password'), '<input type="password" id="old_pwd" autocomplete="current-password">', 'old_pwd');
		}
		AccountPageBase::row(get_label('Enter new password'), '<input type="password" id="pwd1" autocomplete="new-password">', 'pwd1');
		AccountPageBase::row(get_label('Confirm new password'), '<input type="password" id="pwd2" autocomplete="new-password">', 'pwd2');
		AccountPageBase::end_section('<button onclick="changePassword(' . ($no_password ? 'true' : 'false') . ')">' . ($no_password ? get_label('Set password') : get_label('Change password')) . '</button>');

		if ($_profile->user_accounts_count > 1)
		{
			AccountPageBase::start_section(get_label('Merge my accounts'));
			AccountPageBase::row('', '<span class="acc-note">' . get_label('You have [0] accounts with this email.', $_profile->user_accounts_count) . '</span> <a href="merge_user.php?id=' . $this->user_id . '">' . get_label('Merge accounts with the same email to current account.') . '</a>');
			AccountPageBase::end_section();
		}
	}

	protected function js()
	{
		parent::js();
?>
		function changeEmail()
		{
			json.post("api/ops/user.php", { op: 'edit', email: $("#form-email").val() }, refr);
		}

		function changePassword(noPassword)
		{
			var request = noPassword ?
				{ op: 'edit', pwd1: $("#pwd1").val(), pwd2: $("#pwd2").val() } :
				{ op: 'password_change', old_pwd: $("#old_pwd").val(), pwd1: $("#pwd1").val(), pwd2: $("#pwd2").val() };
			json.post(noPassword ? "api/ops/user.php" : "api/ops/account.php", request, function()
			{
				$("#old_pwd, #pwd1, #pwd2").val("");
				if (noPassword)
				{
					refr();
				}
			});
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Sign-in'));

?>
