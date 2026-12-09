<?php

require_once '../include/session.php';
require_once '../include/icon.php';

initiate_session();

// The dialog that changes the pictures of an object: the whole set is laid out, the one the object
// wears is outlined, and clicking another puts it on. include/icon.php holds everything that
// differs between the kinds of object, and include/picture.php explains the model of a set.
//
// Every click is a request of its own - there is no Ok to confirm. That is what makes the dialog
// usable from inside another one: the edit forms open it on their logo row, and a dialog with a
// commit of its own would take the Ok of the form underneath with it.
try
{
	if (!isset($_REQUEST['type']) || !isset($_REQUEST['id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('picture')));
	}
	$type = $_REQUEST['type'];
	$id = (int)$_REQUEST['id'];
	$secondary_id = isset($_REQUEST['secondary_id']) ? (int)$_REQUEST['secondary_id'] : 0;

	$target = get_icon_target($type, $id, $secondary_id, '../');
	dialog_title($target->title);

	$slots = icon_slots($target->dir, $target->id);

	// Wearing none of the set comes first, as an empty cell among the pictures: it is a state and
	// not a picture, and drawing what the object would fall back to there only showed the same
	// picture twice - a player's photo for a tournament falls back to their own. What it is called
	// differs by kind and the target knows it; it is the title of the cell, there being no room
	// for words in a cell the size of an icon.
	echo '<div class="icon-set" id="icon-set">';
	echo '<div class="icon-slot icon-none' . (is_null($target->icon) ? ' icon-current' : '') . '" data-icon="" onclick="pickIcon(\'\')" title="' . $target->none_title . '">';
	// The size of the cell is written on it rather than left to site.css: only php knows what an
	// icon measures, and a dialog is drawn inside a page that was loaded earlier and may still
	// hold the stylesheet as it was then. The stylesheet says what the cell looks like, which is
	// the part that can wait for the next load.
	echo '<span style="display:flex; align-items:center; justify-content:center; width:' . ICON_WIDTH . 'px; height:' . ICON_HEIGHT . 'px;">';
	echo '<svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><line x1="5.6" y1="18.4" x2="18.4" y2="5.6"></line></svg>';
	echo '</span></div></div>';

	echo '<p id="icon-upload-row"><input type="file" id="icon-upload" style="display:none" onchange="uploadIcon()">';
	echo '<button type="button" class="btn norm" onclick="$(\'#icon-upload\').trigger(\'click\')">' . get_label('Upload a picture') . '</button></p>';
?>
	<script>
	var iconType = "<?php echo $type; ?>";
	var iconId = <?php echo $id; ?>;
	var iconSecondary = <?php echo $secondary_id; ?>;
	var iconCode = "<?php echo $target->code; ?>";
	var iconCurrent = <?php echo is_null($target->icon) ? '""' : $target->icon; ?>;
	var iconDeleteTitle = "<?php echo get_label('Delete the picture'); ?>";
	var iconDeleteQuestion = "<?php echo get_label('Are you sure you want to delete this picture?'); ?>";
	// Which pictures something other than this page is showing, and which of those are out of
	// the caller's hands - see IconTarget::note_who_shows_what(). A locked one gets no cross, and
	// api/ops/icon.php refuses it as well, so the rule does not rest on the dialog.
	var iconShared = [<?php echo implode(', ', $target->shared_slots); ?>];
	var iconLocked = [<?php echo implode(', ', $target->locked_slots); ?>];
	var iconSharedQuestion = "<?php echo get_label('This picture is shown in other competitions of the player. Are you sure you want to delete it?'); ?>";
	var iconSlots = [<?php
		$first = true;
		foreach ($slots as $slot)
		{
			echo ($first ? '' : ', ') . '[' . $slot . ', "' . $target->with($slot)->url(ICONS_DIR) . '"]';
			$first = false;
		}
	?>];

	function iconParams(icon)
	{
		let params = { op: "change", type: iconType, id: iconId, icon: icon };
		if (iconSecondary)
		{
			params.secondary_id = iconSecondary;
		}
		return params;
	}

	// One picture of the set: the icon of it, and - where the caller may take it out of the set -
	// the cross that does it.
	function iconCell(slot, url)
	{
		let del = (iconLocked.indexOf(slot) < 0) ?
			'<button type="button" class="icon-del" title="' + iconDeleteTitle + '" onclick="deleteIcon(event, ' + slot + ')">&times;</button>' : '';
		return '<div class="icon-slot" data-icon="' + slot + '" onclick="pickIcon(' + slot + ')">' +
			'<img src="' + url + '" width="<?php echo ICON_WIDTH; ?>" height="<?php echo ICON_HEIGHT; ?>" alt="">' +
			del + '</div>';
	}

	function drawIconSet()
	{
		let set = $("#icon-set");
		for (let i = 0; i < iconSlots.length; ++i)
		{
			set.append(iconCell(iconSlots[i][0], iconSlots[i][1]));
		}
		markIcon(iconCurrent);
		countIcons();
	}

	// Which picture of the set the object wears now.
	function markIcon(icon)
	{
		iconCurrent = (icon === null || icon === undefined) ? "" : icon;
		$("#icon-set .icon-slot").each(function()
		{
			$(this).toggleClass("icon-current", $(this).attr("data-icon") == "" + iconCurrent);
		});
	}

	// No more pictures can be uploaded when every slot of the set is taken. What is counted is the
	// cells with a picture in them - not the crosses, which are not on all of them.
	function countIcons()
	{
		$("#icon-upload-row").toggle($("#icon-set .icon-slot:not(.icon-none)").length < <?php echo ICON_COUNT; ?>);
	}

	// The picture the object wears is redrawn wherever it is on the page behind the dialog. The
	// answer says what it is now - which, with no picture of its own, is the one it falls back to.
	// Not every copy of it is an image: where there is no picture at all a list draws the initials
	// instead, and an initials cell has to become an image before it can show one.
	function showIcon(obj)
	{
		$("[code='" + iconCode + "']").each(function()
		{
			let el = $(this);
			// The band of a page - card_art() - carries the picture and the initials that stand in
			// for it, one of them turned off. Each is reached on its own: they are two elements
			// with the same code, and each knows what to do with the answer.
			if (el.hasClass("art-pic"))
			{
				let own = el.attr("data-fallback") ? !!obj.has_image : !!obj.has_own_image;
				el.attr("src", el.attr("data-tnail") ? obj.tnail_url : obj.icon_url).toggleClass("pic-off", !own);
				// the span the picture is wrapped in goes off with it, unless a closed or canceled
				// sign is in there too - see card_picture()
				el.parent().toggleClass("pic-off", !own && el.siblings("img").length == 0);
				return;
			}
			if (el.hasClass("art-ini"))
			{
				el.toggleClass("pic-off", el.attr("data-fallback") ? !!obj.has_image : !!obj.has_own_image);
				return;
			}
			// A cover - card_cover() - is three elements, and which of them is on changes with the
			// picture: the blurred copy that fills the frame with the picture over it, or the
			// initials in place of both. The blurred copy carries the code and the other two are
			// found beside it; data-fallback on it says the cover is drawn from the whole chain
			// rather than from the picture of the object alone, as the cover of an album is.
			if (el.hasClass("cv-blur"))
			{
				let own = el.attr("data-fallback") ? !!obj.has_image : !!obj.has_own_image;
				let logo = el.siblings("img.cv-logo");
				el.css("background-image", own ? "url('" + obj.tnail_url + "')" : "");
				if (own)
				{
					logo.attr("src", obj.tnail_url);
				}
				else
				{
					logo.removeAttr("src");
				}
				el.toggleClass("pic-off", !own);
				logo.toggleClass("pic-off", !own);
				el.siblings(".pc-fallback").toggleClass("pic-off", own);
				return;
			}
			if (el.is("img"))
			{
				let tnail = (el.attr("src") || "").indexOf("<?php echo TNAILS_DIR; ?>") >= 0;
				el.attr("src", tnail ? obj.tnail_url : obj.icon_url);
				return;
			}
			if (!obj.has_image)
			{
				return;
			}
			let img = $("<img>").attr("code", iconCode).attr("src", el.hasClass("art-ini") ? obj.tnail_url : obj.icon_url).attr("alt", "");
			if (el.hasClass("av"))
			{
				// The round frame of an avatar is the cell itself, coloured for the player; the
				// picture goes inside it, and the colour and the letters go away.
				el.removeAttr("code").removeAttr("aria-hidden").removeClass("t1 t2 t3 t4 t5 t6").empty().append(img);
			}
			else
			{
				el.replaceWith(img);
			}
		});
	}

	// Picking a picture is the whole of what the dialog is for, so it closes on the click that
	// picks one. Uploading and deleting leave it open: they change the set, and what to do next is
	// still in it. Only this dialog is closed - the edit form it may have been opened from stays.
	function pickIcon(icon)
	{
		json.post("api/ops/icon.php", iconParams(icon), function(obj)
		{
			showIcon(obj);
			$("#icon-set").closest(".ui-dialog-content").dialog("close");
		});
	}

	function deleteIcon(e, icon)
	{
		e.stopPropagation();
		dlg.yesNo(iconShared.indexOf(icon) < 0 ? iconDeleteQuestion : iconSharedQuestion, null, null, function()
		{
			let params = iconParams(iconCurrent);
			params["delete"] = icon;
			json.post("api/ops/icon.php", params, function(obj)
			{
				$("#icon-set .icon-slot[data-icon='" + icon + "']").remove();
				markIcon(obj.icon);
				countIcons();
				showIcon(obj);
			});
		});
	}

	// A picture is put on as soon as it is uploaded: it goes into a free slot of the set, so there
	// is a new one to show and nothing of the old is touched.
	function uploadIcon()
	{
		json.upload("api/ops/icon.php",
		{
			op: "upload",
			type: iconType,
			id: iconId,
			secondary_id: iconSecondary,
			picture: document.getElementById("icon-upload").files[0]
		},
		<?php echo UPLOAD_LOGO_MAX_SIZE; ?>,
		function(obj)
		{
			$("#icon-set").append(iconCell(obj.icon, obj.icon_url));
			markIcon(obj.icon);
			countIcons();
			showIcon(obj);
		});
	}

	drawIconSet();
	</script>
<?php
	echo '<ok>';
}
catch (Exception $e)
{
	Exc::log($e);
	echo '<error=' . $e->getMessage() . '>';
}

?>
