<?php

// The link that gives a player the account they asked for - see account_claim_request() in include/account_claim.php.
return array
(
	PRODUCT_NAME . ': [user_name]',
	"<p>Hello!</p>\r\n<p>You have asked for the account <b>[user_name]</b> on " . PRODUCT_NAME . ", which has no email yet.</p>\r\n<p>Please <a href=\"[url]\">click here</a> to take it. It will get this email, and you will set a password for it.</p>\r\n<p>The managers of the club and the administrators will be told. If it is not your account, they will take it back.</p>\r\n<p>If you have not asked for it, please ignore this email.</p>",
	"Hello!\r\n\r\nYou have asked for the account [user_name] on " . PRODUCT_NAME . ", which has no email yet.\r\n\r\nPlease go to [url] to take it. It will get this email, and you will set a password for it.\r\n\r\nThe managers of the club and the administrators will be told. If it is not your account, they will take it back.\r\n\r\nIf you have not asked for it, please ignore this email.\r\n"
);

?>
