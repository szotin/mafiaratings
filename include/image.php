<?php

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/pages.php';
require_once __DIR__ . '/picture.php';
require_once __DIR__ . '/cards.php';

define('TNAIL_OPTION_SCALE', 0);
define('TNAIL_OPTION_CUT', 1);
define('TNAIL_OPTION_FIT_SCALE', 2);
define('TNAIL_OPTION_FIT', 3);

function image_selected($input_name)
{
	global $_FILES;
	return $_FILES[$input_name]['name'] != '';
}

function is_file_png($filename)
{
	$pos = strrpos($filename, '.'); 
	if ($pos === false)
	{
		throw new Exc(get_label('[0] is not a valid picture file.', $filename));
	} 
	
	$ext = substr($filename, $pos+1);
	if (strcasecmp($ext, 'jpg') == 0 || strcasecmp($ext, 'jpeg') == 0)
	{
		return false;
	}
	
	if (strcasecmp($ext, 'png') == 0)
	{
		return true;
	}
	throw new Exc(get_label('[0] is not a picture file of supported types. We only support jpg, png and webp.', $filename));
}

// What kind of picture an uploaded file is: IMAGETYPE_JPEG, IMAGETYPE_PNG or IMAGETYPE_WEBP. It is read
// from the file itself, which knows better than its name - a phone saves a webp as .jpg as often as not;
// the name decides only when the file says nothing.
function uploaded_image_type($tmp_filename, $src_filename)
{
	$info = @getimagesize($tmp_filename);
	if ($info !== false)
	{
		switch ($info[2])
		{
			case IMAGETYPE_JPEG:
			case IMAGETYPE_PNG:
				return $info[2];
			case IMAGETYPE_WEBP:
				if (!function_exists('imagecreatefromwebp'))
				{
					throw new Exc(get_label('[0] is not a picture file of supported types. We only support jpg, png and webp.', $src_filename));
				}
				return $info[2];
		}
	}
	// Not even a webp is taken at its name: a file getimagesize() does not know is no picture, and
	// imagecreatefromwebp() stops the whole request on one, where the others only return false.
	$pos = strrpos($src_filename, '.');
	if ($info === false && $pos !== false && strcasecmp(substr($src_filename, $pos + 1), 'webp') == 0)
	{
		throw new Exc(get_label('Bad image format'));
	}
	return is_file_png($src_filename) ? IMAGETYPE_PNG : IMAGETYPE_JPEG;
}

function generate_thumbnail($img, $t_width, $t_height, $t_option = TNAIL_OPTION_FIT)
{
	$i_width = imagesx($img);
	$i_height = imagesy($img);
	$src_x = 0;
	$src_y = 0;
	$dst_x = 0;
	$dst_y = 0;
	if ($t_width > 0)
	{
		$width = $t_width;
		if ($t_height > 0)
		{
			$height = $t_height;
			switch ($t_option)
			{
				case TNAIL_OPTION_CUT:
					if ($t_width * $i_height < $i_width * $t_height)
					{
						$src_x = $i_width;
						$i_width = floor(($t_width * $i_height) / $t_height);
						$src_x -= $i_width;
						$src_x = floor($src_x / 2);
					}
					else
					{
						$i_height = floor(($t_height * $i_width) / $t_width);
					}
					break;
					
				case TNAIL_OPTION_FIT_SCALE:
					if ($t_width * $i_height < $i_width * $t_height)
					{
						$width = $t_width;
						$height = floor(($t_width * $i_height) / $i_width);
						$dst_y = floor(($t_height - $height) / 2);
					}
					else
					{
						$width = floor(($i_width * $t_height) / $i_height);
						$height = $t_height;
						$dst_x = floor(($t_width - $width) / 2);
					}
					break;
					
				case TNAIL_OPTION_FIT:
					if ($t_height >= $i_height && $t_width >= $i_width)
					{
						$width = $i_width;
						$height = $i_height;
						$dst_x = floor(($t_width - $width) / 2);
						$dst_y = floor(($t_height - $height) / 2);
					}
					else if ($t_width * $i_height < $i_width * $t_height)
					{
						$width = $t_width;
						$height = floor(($t_width * $i_height) / $i_width);
						$dst_y = floor(($t_height - $height) / 2);
					}
					else
					{
						$width = floor(($i_width * $t_height) / $i_height);
						$height = $t_height;
						$dst_x = floor(($t_width - $width) / 2);
					}
					break;
			}
		}
		else
		{
			$t_height = $height = floor(($i_height * $t_width) / $i_width);
		}
	}
	else if ($t_height > 0)
	{
		$t_width = $width = floor(($i_width * $t_height) / $i_height);
		$height = $t_height;
	}
	else
	{
		$t_width = $width = $i_width;
		$t_height = $height = $i_height;
	}
	
	$t_img = imagecreatetruecolor($t_width, $t_height);
	imagealphablending($t_img, false);
	imagesavealpha($t_img, true);
	
	$transp = imagecolorallocatealpha($t_img, 220, 220, 220, 127);
	imagefill($t_img, 0, 0, $transp);
	imagecolortransparent($t_img, $transp);
	
	imagecopyresampled($t_img, $img, $dst_x, $dst_y, $src_x, $src_y, $width, $height, $i_width, $i_height);
	
	return $t_img;
}

function upload_image($input_name, $dst_filename)
{
	global $_FILES;

/*	echo '<pre>';
	print_r($_FILES);
	echo '</pre>';*/
	if (!isset($_FILES[$input_name]))
	{
		throw new FatalExc(get_label('Failed to upload [0].', get_label('file')));
	}
	$file = $_FILES[$input_name];
	
	$src_filename = $file['name'];
	if ($src_filename == '')
	{
		throw new Exc(get_label('Please select a picture to upload.'));
	}
	
	if ($file['error'])
	{
		throw new Exc(get_label('Unable to upload [0]. File is too big.', $src_filename));
	}

	$tmp_filename = $file['tmp_name'];
	if (!is_uploaded_file($tmp_filename))
	{
		throw new Exc(get_label('Failed to upload [0].', $src_filename));
	}
	
	$src_type = uploaded_image_type($tmp_filename, $src_filename);
	$is_dst_png = is_file_png($dst_filename);

	// Sometimes we run out of memory. Hopefully running gc before working with memory helps...
	gc_enable(); // Enable Garbage Collector
//	var_dump(gc_collect_cycles()); // returns # of elements cleaned up
	gc_disable(); // Disable Garbage Collector

	switch ($src_type)
	{
		case IMAGETYPE_PNG:
			$img = @imagecreatefrompng($tmp_filename);
			break;
		case IMAGETYPE_WEBP:
			$img = @imagecreatefromwebp($tmp_filename);
			break;
		default:
			$img = @imagecreatefromjpeg($tmp_filename);
			break;
	}
	if (!$img)
	{
		throw new Exc(get_label('Bad image format'));
	}

	// The site keeps its pictures as png (logos, people) or jpg (photos), whatever they came as: a
	// file of that kind is taken as it is, any other is written anew. A webp keeps its transparency
	// in a png.
	if ($is_dst_png)
	{
		if ($src_type == IMAGETYPE_PNG)
		{
			copy($tmp_filename, $dst_filename);
		}
		else
		{
			imagealphablending($img, false);
			imagesavealpha($img, true);
			imagepng($img, $dst_filename);
		}
	}
	else if ($src_type == IMAGETYPE_JPEG)
	{
		copy($tmp_filename, $dst_filename);
	}
	else
	{
		// A jpg has no transparency: what was transparent would come out black, so it goes on white.
		$flat = imagecreatetruecolor(imagesx($img), imagesy($img));
		imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
		imagecopy($flat, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
		imagedestroy($img);
		$img = $flat;
		imagejpeg($img, $dst_filename);
	}
	
/*	if (!imagefilter($img, IMG_FILTER_GRAYSCALE))
	{
		throw new Exc(get_label('Unable to convert image to grayscale.'));
	}*/
	
	return $img;
}

function build_photo_tnail($dir, $id, $t_option = TNAIL_OPTION_FIT, $img = NULL)
{
	if ($img == NULL)
	{
		$img = imagecreatefromjpeg($dir . $id . '.jpg');
		if (!$img)
		{
			throw new Exc(get_label('Bad image format'));
		}
	}

	$t_img = generate_thumbnail($img, EVENT_PHOTO_WIDTH, 0, $t_option);
	$t_dir = $dir . TNAILS_DIR;
	if (!is_dir($t_dir))
	{
		mkdir($t_dir, 0777, true);
	}
	imagejpeg($t_img, $t_dir . $id . '.jpg');
	imagedestroy($t_img);
}

function upload_photo($input_name, $dir, $id, $t_option = TNAIL_OPTION_FIT)
{
	if (!is_dir($dir))
	{
		mkdir($dir, 0777, true);
	}
	$img = upload_image($input_name, $dir . $id . '.jpg');
	build_photo_tnail($dir, $id, $t_option, $img);
	imagedestroy($img);
}

// Which slots of the set exist, in order. The database keeps only the current one, so the set
// itself is read off the disk.
function icon_slots($dir, $id)
{
	$slots = array();
	for ($i = 0; $i < ICON_COUNT; ++$i)
	{
		if (file_exists($dir . icon_filename($id, $i)))
		{
			$slots[] = $i;
		}
	}
	return $slots;
}

// The lowest slot of the set with no picture in it, or -1 when all ICON_COUNT of them are taken.
function free_icon_slot($dir, $id)
{
	for ($i = 0; $i < ICON_COUNT; ++$i)
	{
		if (!file_exists($dir . icon_filename($id, $i)))
		{
			return $i;
		}
	}
	return -1;
}

// Takes a picture out of the set: the file itself and the thumbnail and the icon built from it.
function delete_icon($dir, $id, $icon)
{
	$filename = icon_filename($id, $icon);
	foreach (array(SOURCE_DIR, TNAILS_DIR, ICONS_DIR) as $sub_dir)
	{
		$file = $dir . $sub_dir . $filename;
		if (file_exists($file))
		{
			unlink($file);
		}
	}
}

// Moves the pictures of one set into the free slots of another, and answers which slot each of
// them is in now - NULL for a picture that had to go because the other set was full. What pointed
// at the old slots is the caller's to repoint.
function move_icon_set($dir, $src_id, $dst_id)
{
	$map = array();
	foreach (icon_slots($dir, $src_id) as $slot)
	{
		$free = free_icon_slot($dir, $dst_id);
		if ($free < 0)
		{
			delete_icon($dir, $src_id, $slot);
			$map[$slot] = NULL;
			continue;
		}
		$from = icon_filename($src_id, $slot);
		$to = icon_filename($dst_id, $free);
		foreach (array(SOURCE_DIR, TNAILS_DIR, ICONS_DIR) as $sub_dir)
		{
			if (file_exists($dir . $sub_dir . $from))
			{
				rename($dir . $sub_dir . $from, $dir . $sub_dir . $to);
			}
		}
		$map[$slot] = $free;
	}
	return $map;
}

function build_pic_tnail($dir, $id, $icon, $t_option = TNAIL_OPTION_FIT, $img = NULL)
{
	$filename = icon_filename($id, $icon);
	$kill_image = false;
	if ($img == NULL)
	{
		$file = $dir . $filename;
		if (!file_exists($file))
		{
			throw new Exc(get_label('Missing file [0]', $file));
		}
		$img = imagecreatefrompng($file);
		if (!$img)
		{
			throw new Exc(get_label('Bad image format [0]', $file));
		}
		$kill_image = true;
	}

	$t_img = generate_thumbnail($img, TNAIL_WIDTH, TNAIL_HEIGHT, $t_option);
	$t_dir = $dir . TNAILS_DIR;
	if (!is_dir($t_dir))
	{
		mkdir($t_dir, 0777, true);
	}
	imagepng($t_img, $t_dir . $filename);
	imagedestroy($t_img);

	$t_img = generate_thumbnail($img, ICON_WIDTH, ICON_HEIGHT, $t_option);
	$t_dir = $dir . ICONS_DIR;
	if (!is_dir($t_dir))
	{
		mkdir($t_dir, 0777, true);
	}
	imagepng($t_img, $t_dir . $filename);
	imagedestroy($t_img);
	
	if ($kill_image)
	{
		imagedestroy($img);
	}
}

// Puts an uploaded picture into a slot of the object's set and builds the thumbnail and the icon
// from it. $icon is the slot to write; NULL - the usual case - means the lowest free one, so that
// the picture is added to the set and gets a name the browser has never seen. Returns the slot,
// which is what goes into the object's icon column to make the picture the current one.
function upload_logo($input_name, $dir, $id, $icon = NULL, $t_option = TNAIL_OPTION_FIT)
{
	if (!is_dir($dir))
	{
		mkdir($dir, 0777, true);
	}
	if (is_null($icon))
	{
		$icon = free_icon_slot($dir, $id);
		if ($icon < 0)
		{
			throw new Exc(get_label('No more than [0] pictures can be kept. Delete one of them to upload another.', ICON_COUNT));
		}
	}
	$img = upload_image($input_name, $dir . icon_filename($id, $icon));
	build_pic_tnail($dir, $id, $icon, $t_option, $img);
	imagedestroy($img);
	return $icon;
}

function show_photo_thumbnails($page, $condition)
{
	list ($count) = Db::record(get_label('photo'), 'SELECT count(*) FROM photos p WHERE ' . $condition);
	
	show_pages_navigation('album_photos.php?id=' . $album->id, $page, PHOTO_ROW_COUNT * PHOTO_COL_COUNT, $count);
	
	$query = new DbQuery('SELECT p.id FROM photos p WHERE ' . $condition . ' ORDER BY p.id DESC LIMIT ' . ($page * PHOTO_ROW_COUNT * PHOTO_COL_COUNT) . ',' . (PHOTO_ROW_COUNT * PHOTO_COL_COUNT));
	echo '<table class="bordered" width="100%">';
	$col_count = 0;
	$picture_width = CONTENT_WIDTH / PHOTO_COL_COUNT - 20;
	while ($row = $query->next())
	{
		$photo_id = $row[0];
		if ($col_count == 0)
		{
			echo '<tr>';
		}
		
		echo '<td width="' . ($picture_width + 2) . '" align="center" valign="top"><a href="photo.php?id=' . $photo_id . '&page=' . $page . '&bck=1">';
		echo '<img src="' . PHOTOS_DIR . TNAILS_DIR . $photo_id . '.jpg" width="' . $picture_width . '" border="0">';
		echo '</a></td>';
		
		++$col_count;
		if ($col_count == PHOTO_COL_COUNT)
		{
			$col_count = 0;
			echo '</tr>';
		}
	}
	if ($col_count > 0)
	{
		do
		{
			echo '<td width="' . ($picture_width - 2) . '">&nbsp;</td>';
			++$col_count;
			
		} while ($col_count < PHOTO_COL_COUNT);
	}
	echo '</table>';
}

// The picture of an object is the button that changes it: it opens the dialog of the whole set of
// its pictures - form/icon.php, through mr.changeIcon. $pic_code says what kind of picture it is
// and $secondary_id, for a photo of a player, which competition it is the photo for.
function start_change_icon_button($pic_code, $id, $secondary_id = NULL)
{
	echo '<button type="button" class="upload" onclick="mr.changeIcon(\'' . $pic_code . '\', ' . $id . (is_null($secondary_id) ? '' : ', ' . $secondary_id) . ')">';
}

function end_change_icon_button()
{
	echo '</button>';
}

?>
