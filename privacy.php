<?php

// The privacy policy. Its text, in each language, is in include/languages/<lang>/privacy.php.
// Google and Facebook ask for this address when the site logs people in with them.

require_once 'include/page_base.php';

class Page extends PageBase
{
	protected function show_body()
	{
		global $_lang;

		$file = __DIR__ . '/include/languages/' . get_lang_code($_lang) . '/privacy.php';
		if (!file_exists($file))
		{
			$file = __DIR__ . '/include/languages/en/privacy.php';
		}
		$text = include $file;
		echo '<div class="privacy">' . str_replace(array('[0]', '[1]', '[2]'), array(PRODUCT_NAME, PRODUCT_SITE, PRODUCT_EMAIL), $text) . '</div>';
	}
}

$page = new Page();
$page->run(get_label('Privacy policy'));

?>
