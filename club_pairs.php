<?php

require_once 'include/seating.php';
require_once 'include/club.php';
require_once 'include/cards.php';

class Page extends ClubPageBase
{
	protected function prepare()
	{
		parent::prepare();
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE, $this->id);
	}

	protected function show_body()
	{
		global $_lang;

		$pairs_map = array();

		$query = new DbQuery(
			'SELECT u1.id, nu1.name, u1.icon, cu1.icon,' .
			' u2.id, nu2.name, u2.icon, cu2.icon, p.policy' .
			' FROM pairs p' .
			' JOIN users u1 ON u1.id = p.user1_id' .
			' JOIN users u2 ON u2.id = p.user2_id' .
			' JOIN names nu1 ON nu1.id = u1.name_id AND (nu1.langs & ' . $_lang . ') <> 0' .
			' JOIN names nu2 ON nu2.id = u2.name_id AND (nu2.langs & ' . $_lang . ') <> 0' .
			' LEFT OUTER JOIN club_regs cu1 ON cu1.user_id = u1.id AND cu1.club_id = ?' .
			' LEFT OUTER JOIN club_regs cu2 ON cu2.user_id = u2.id AND cu2.club_id = ?',
			$this->id, $this->id);
		while ($row = $query->next())
		{
			list ($user1_id, $user1_name, $user1_icon, $user1_club_icon,
			      $user2_id, $user2_name, $user2_icon, $user2_club_icon, $policy) = $row;
			$pair = new stdClass();
			$pair->user1_id         = (int)$user1_id;
			$pair->user1_name       = $user1_name;
			$pair->user1_icon       = is_null($user1_icon) ? NULL : (int)$user1_icon;
			$pair->user1_club_icon  = is_null($user1_club_icon) ? NULL : (int)$user1_club_icon;
			$pair->user2_id         = (int)$user2_id;
			$pair->user2_name       = $user2_name;
			$pair->user2_icon       = is_null($user2_icon) ? NULL : (int)$user2_icon;
			$pair->user2_club_icon  = is_null($user2_club_icon) ? NULL : (int)$user2_club_icon;
			$pair->policy           = (int)$policy;
			$pair->source           = get_label('Global');
			$pairs_map[$user1_id . '_' . $user2_id] = $pair;
		}

		$query = new DbQuery(
			'SELECT u1.id, nu1.name, u1.icon, cu1.icon,' .
			' u2.id, nu2.name, u2.icon, cu2.icon, p.policy' .
			' FROM club_pairs p' .
			' JOIN users u1 ON u1.id = p.user1_id' .
			' JOIN users u2 ON u2.id = p.user2_id' .
			' JOIN names nu1 ON nu1.id = u1.name_id AND (nu1.langs & ' . $_lang . ') <> 0' .
			' JOIN names nu2 ON nu2.id = u2.name_id AND (nu2.langs & ' . $_lang . ') <> 0' .
			' LEFT OUTER JOIN club_regs cu1 ON cu1.user_id = u1.id AND cu1.club_id = ?' .
			' LEFT OUTER JOIN club_regs cu2 ON cu2.user_id = u2.id AND cu2.club_id = ?' .
			' WHERE p.club_id = ?',
			$this->id, $this->id, $this->id);
		while ($row = $query->next())
		{
			list ($user1_id, $user1_name, $user1_icon, $user1_club_icon,
			      $user2_id, $user2_name, $user2_icon, $user2_club_icon, $policy) = $row;
			$key = $user1_id . '_' . $user2_id;
			if (isset($pairs_map[$key]))
			{
				$pairs_map[$key]->policy = (int)$policy;
				$pairs_map[$key]->source = get_label('In this club');
			}
			else
			{
				$pair = new stdClass();
				$pair->user1_id         = (int)$user1_id;
				$pair->user1_name       = $user1_name;
				$pair->user1_icon       = is_null($user1_icon) ? NULL : (int)$user1_icon;
				$pair->user1_club_icon  = is_null($user1_club_icon) ? NULL : (int)$user1_club_icon;
				$pair->user2_id         = (int)$user2_id;
				$pair->user2_name       = $user2_name;
				$pair->user2_icon       = is_null($user2_icon) ? NULL : (int)$user2_icon;
				$pair->user2_club_icon  = is_null($user2_club_icon) ? NULL : (int)$user2_club_icon;
				$pair->policy           = (int)$policy;
				$pair->source           = get_label('In this club');
				$pairs_map[$key]        = $pair;
			}
		}

		$pairs = array_values(array_filter($pairs_map, function($p) { return $p->policy != PAIR_POLICY_NOTHING; }));
		usort($pairs, function($a, $b) { return $a->user1_id - $b->user1_id; });

		$user_pic = new Picture(USER_CLUB_PICTURE, new Picture(USER_PICTURE));

		// The list of the v3 design, after ratings.php: the button that creates a pair in the toolbar,
		// the table in a sheet, a player in each of the two columns.
		echo '<div class="toolbar"><span class="count">' . get_label('[0] pairs', count($pairs)) . '</span>';
		echo '<a class="btn tb-create" href="#" onclick="createPair(); return false;">' . PageBase::icon('plus') . '<span>' . get_label('Create new pair') . '</span></a></div>';
		echo '<div class="sheet"><table class="tbl">';
		echo '<thead><tr><th scope="col"></th>';
		echo '<th scope="col">' . get_label('Player [0]', 1) . '</th>';
		echo '<th scope="col">' . get_label('Player [0]', 2) . '</th>';
		echo '<th scope="col">' . get_label('Policy') . '</th>';
		echo '<th class="p2" scope="col">' . get_label('Where the policy is set') . '</th></tr></thead><tbody>';
		foreach ($pairs as $pair)
		{
			echo '<tr>';
			echo '<td class="tb-btns"><button class="icon" onclick="deletePair(' . $pair->user1_id . ',' . $pair->user2_id . ')" title="' . get_label('Delete pair') . '">' . PageBase::icon('trash') . '</button></td>';
			for ($i = 1; $i <= 2; ++$i)
			{
				$id = $pair->{'user' . $i . '_id'};
				$name = $pair->{'user' . $i . '_name'};
				$user_pic->
					set($id, $name, 0, $pair->{'user' . $i . '_club_icon'}, 'c' . $this->id)->
					set($id, $name, 0, $pair->{'user' . $i . '_icon'});
				echo '<td><a class="who" href="user_info.php?id=' . $id . '&bck=1">' . card_avatar_of($user_pic, $id, $name, '') .
					'<span class="who-txt"><span class="who-name">' . $name . '</span></span></a></td>';
			}
			echo '<td class="dim">' . get_pair_policy_name($pair->policy) . '</td>';
			echo '<td class="p2 dim">' . $pair->source . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	protected function js()
	{
		parent::js();
?>
		function createPair()
		{
			dlg.form("form/pair_create.php?club_id=<?php echo $this->id; ?>", refr, 600);
		}

		function deletePair(user1Id, user2Id)
		{
			var html = '<p><?php echo get_label('Are you sure you want to delete this pair?'); ?></p>';
			html += '<p><label><input type="checkbox" id="delete-pair-club-only"> <?php echo get_label('for this club only'); ?></label></p>';
			dlg.custom(html, "<?php echo get_label('Confirmation'); ?>", null,
			{
				yes: { id: "dlg-yes", text: "<?php echo get_label('Yes'); ?>", click: function()
				{
					var global = $('#delete-pair-club-only').is(':checked') ? 0 : 1;
					$(this).dialog('close');
					json.post("api/ops/seating.php",
					{
						op: "delete_pair"
						, club_id: <?php echo $this->id; ?>
						, user1_id: user1Id
						, user2_id: user2Id
						, global: global
					}, refr);
				}},
				no: { id: "dlg-no", text: "<?php echo get_label('No'); ?>", click: function() { $(this).dialog('close'); } }
			});
		}
<?php
	} 
}

$page = new Page();
$page->run(get_label('Club pairs'));

?>
