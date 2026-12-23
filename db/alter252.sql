-- The notifications in Telegram - see include/telegram.php.
--
-- telegram_id is the chat of the user with the bot of the site: the bot can not write to anybody by the name, only
-- to a chat the user has opened with it themselves (/start in it, by the link of their settings). telegram_name is
-- what they are called there, @name or the name - for showing them which Telegram is linked; it may be out of date.
-- Whether the notifications go there is the flag 0x800 of users (USER_FLAG_TELEGRAM): the chat stays linked
-- while they are off.
ALTER TABLE users ADD COLUMN telegram_id BIGINT NULL DEFAULT NULL, ADD COLUMN telegram_name VARCHAR(64) NULL DEFAULT NULL;
ALTER TABLE users ADD KEY user_telegram (telegram_id);

-- When a notification went to Telegram, as email_time is when it went into the daily email: NULL - it is still to
-- go, 0 - it is not for Telegram (the user had it off, or had no chat, when it was made).
ALTER TABLE notifications ADD COLUMN telegram_time INT NULL DEFAULT NULL;
-- Those made before are not: nobody had a chat yet.
UPDATE notifications SET telegram_time = 0;
