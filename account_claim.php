<?php

require_once 'include/general_page_base.php';
require_once 'include/account_claim.php';

// A request for an account without an email, by a player who said it was theirs - see include/account_claim.php.
// The managers of the main club of the account and the administrators come here from the notification, and may
// take the account back when it is not theirs.
class Page extends GeneralPageBase
{
	private $claim = NULL;

	protected function prepare()
	{
		global $_lang;

		parent::prepare();
		check_permissions(PERMISSION_USER);

		if (!isset($_REQUEST['id']))
		{
			throw new FatalExc(get_label('Unknown [0]', get_label('request')));
		}

		$query = new DbQuery(
			'SELECT c.id, c.user_id, nu.name, u.email, u.games, nct.name, c.club_id, ncl.name, c.email, c.request_time, c.confirm_time, c.cancel_time, nb.name' .
			' FROM account_claims c' .
			' JOIN users u ON u.id = c.user_id' .
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & ' . $_lang . ') <> 0' .
			' JOIN cities ct ON ct.id = u.city_id' .
			' JOIN names nct ON nct.id = ct.name_id AND (nct.langs & ' . $_lang . ') <> 0' .
			' LEFT OUTER JOIN clubs cl ON cl.id = c.club_id' .
			' LEFT OUTER JOIN names ncl ON ncl.id = cl.name_id AND (ncl.langs & ' . $_lang . ') <> 0' .
			' LEFT OUTER JOIN users b ON b.id = c.canceled_by' .
			' LEFT OUTER JOIN names nb ON nb.id = b.name_id AND (nb.langs & ' . $_lang . ') <> 0' .
			' WHERE c.id = ?', (int)$_REQUEST['id']);
		if (!($row = $query->next()))
		{
			throw new FatalExc(get_label('Unknown [0]', get_label('request')));
		}
		$c = new stdClass();
		list ($c->id, $c->user_id, $c->name, $c->account_email, $c->games, $c->city, $c->club_id, $c->club, $c->email, $c->request_time, $c->confirm_time, $c->cancel_time, $c->canceled_by) = $row;
		if (!account_claim_can_cancel($c->club_id))
		{
			throw new FatalExc(get_label('No permissions'));
		}
		$this->claim = $c;
	}

	protected function show_body()
	{
		$c = $this->claim;
		$timezone = get_timezone();
		$esc = function($text) { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8', false); };

		echo '<div class="sheet"><dl class="kv">';
		echo '<dt>' . get_label('Account') . '</dt><dd><a href="user_info.php?bck=1&id=' . (int)$c->user_id . '">' . $c->name . '</a>, ' . $c->city;
		echo ' &middot; ' . get_label('Games played') . ': ' . (int)$c->games . '</dd>';
		echo '<dt>' . get_label('Club') . '</dt><dd>' . (is_null($c->club) ? '&mdash;' : $c->club) . '</dd>';
		echo '<dt>' . get_label('Email given') . '</dt><dd>' . $esc($c->email) . '</dd>';
		echo '<dt>' . get_label('Asked for') . '</dt><dd>' . format_date($c->request_time, $timezone, true) . '</dd>';
		echo '<dt>' . get_label('Given') . '</dt><dd>' . (is_null($c->confirm_time) ? get_label('Not yet: the link sent to the email has not been opened.') : format_date($c->confirm_time, $timezone, true)) . '</dd>';
		if (!is_null($c->cancel_time))
		{
			echo '<dt>' . get_label('Taken back') . '</dt><dd>' . format_date($c->cancel_time, $timezone, true);
			if (!is_null($c->canceled_by))
			{
				echo ', ' . $c->canceled_by;
			}
			echo '</dd>';
		}
		echo '</dl>';

		if (!is_null($c->confirm_time) && is_null($c->cancel_time))
		{
			echo '<p>' . get_label('If the account is not theirs, take it back. It will have no email and no password again, as before, and whoever has it will be logged out of it.') . '</p>';
			echo '<p><button type="button" class="btn" onclick="cancelClaim()">' . get_label('Take the account back') . '</button></p>';
		}
		echo '</div>';
	}

	protected function js()
	{
		parent::js();
		// A guest, or somebody without the right to it, is stopped in prepare(), and the script is written anyway.
		if (is_null($this->claim))
		{
			return;
		}
?>
		function cancelClaim()
		{
			dlg.yesNo(<?php echo json_encode(get_label('Take the account [0] back from [1]?', $this->claim->name, $this->claim->email), JSON_HEX_TAG); ?>, null, null, function()
			{
				json.post("api/ops/account.php", { op: 'claim_cancel', claim_id: <?php echo (int)$this->claim->id; ?> }, refr);
			});
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Account request'));

?>
