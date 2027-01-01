<?php

define('PAGE_WIDTH', 1020);
define('CONTENT_WIDTH', 986);

define('PAGE_STATE_EMPTY', 0);
define('PAGE_STATE_HEADER', 1);
define('PAGE_STATE_FOOTER', 2);

define('AGENT_BROWSER', 0);
define('AGENT_IPOD', 1);
define('AGENT_IPHONE', 2);
define('AGENT_IPAD', 3);
define('AGENT_ANDROID', 4);
define('AGENT_WEBOS', 5);

// permission flags - applicable to user-club; user-league; user-event; user-tournament; and user-series
define('USER_PERM_PLAYER', 0x1);
define('USER_PERM_REFEREE', 0x2);
define('USER_PERM_MANAGER', 0x4);
define('USER_PERM_ADMIN', 0x8);
define('USER_PERM_MASK', 0xf); // USER_PERM_ADMIN

// user-league flags
// 01 - 0x0001 -      1 - reserved (not to interfere with user-club perm flag player)
// 02 - 0x0002 -      2 - reserved (not to interfere with user-club perm flag referee)
// 03 - 0x0004 -      4 - reserved (not to interfere with user-club perm flag manager)
// 04 - 0x0008 -      8 - reserved (not to interfere with user perm flag admin)
// 16 - 0x8000 -  32768 - perm manager
define('USER_LEAGUE_PERM_MANAGER', 0x8000);
define('USER_LEAGUE_PERM_MASK', 0x8000); // USER_LEAGUE_PERM_MANAGER

// user-club flags
// 01 - 0x0001 -      1 - perm player
// 02 - 0x0002 -      2 - perm mod
// 03 - 0x0004 -      4 - perm manager
// 04 - 0x0008 -      8 - reserved (not to interfere with user perm flag admin)
// 05 - 0x0010 -     16 - available (was: subscribed to the mailings of the club; cleared by alter243)
// 06 - 0x0020 -     32 - available
// 07 - 0x0040 -     64 - available
// 08 - 0x0080 -    128 - available
// 09 - 0x0100 -    256 - available
// 16 - 0x8000 -  32768 - reserved (not to interfere with user-league perm flag manager)
define('USER_CLUB_NEW_PLAYER_FLAGS', 0);

// Shared across event_regs, tournament_regs, and series_regs. Bit 0x400 is reserved in all three
// flag sets so the same constant can be used regardless of registration type.
define('USER_FLAG_EXHIBITION_PLAYER', 0x400);

// The player takes part, and is shown in the standings of the competition, but the competition
// does not count for them one level up: a tournament registration means the tournament brings
// them nothing in any series it belongs to, an event registration means the event brings them
// nothing in its tournament.
//
// Named after the common reason - a substitute plays a final without having qualified for it -
// but it also covers a player already through to the next stage who enters another qualifier.
//
// That is the whole difference from USER_FLAG_EXHIBITION_PLAYER, who is not shown at all. Bit
// 0x4000 is reserved in all three registration flag sets, same as 0x400 above.
define('USER_FLAG_SUBSTITUTE', 0x4000);

// user-event flags
// 01 - 0x0001 -      1 - perm player
// 02 - 0x0002 -      2 - perm mod
// 03 - 0x0004 -      4 - perm manager
// 04 - 0x0008 -      8 - reserved (not to interfere with user perm flag admin)
// 05 - 0x0010 -     16 - available
// 06 - 0x0020 -     32 - available
// 07 - 0x0040 -     64 - available
// 11 - 0x0400 -   1024 - USER_FLAG_EXHIBITION_PLAYER (excluded from standings)
// 15 - 0x4000 -  16384 - USER_FLAG_SUBSTITUTE (shown in the event, not counted in its tournament)
define('USER_EVENT_NEW_PLAYER_FLAGS', 0);

// user-tournament flags
// 01 - 0x0001 -      1 - perm player
// 02 - 0x0002 -      2 - perm mod
// 03 - 0x0004 -      4 - perm manager
// 04 - 0x0008 -      8 - reserved (not to interfere with user perm flag admin)
// 05 - 0x0010 -     16 - the chief referee of the tournament: one at most; a referee (perm mod) as well
// 06 - 0x0020 -     32 - a video referee of the tournament: any number of them; a referee (perm mod) as well
// 07 - 0x0040 -     64 - available
// 08 - 0x0080 -    128 - user applied by themself. They is not accepted for the tournament yet.
// 09 - 0x0100 -    256 - tournament management is notified about this registration. It is checked only when USER_TOURNAMENT_FLAG_NOT_ACCEPTED is set.
// 11 - 0x0400 -   1024 - USER_FLAG_EXHIBITION_PLAYER (excluded from standings and series scoring)
// 15 - 0x4000 -  16384 - USER_FLAG_SUBSTITUTE (shown in the tournament, not counted in any series)
// The chief referee and the video referees are referees with one more thing to do: an appeal against the
// decline of an objection to a game of the tournament goes to them, and only they decide it. With none of
// them, it goes to all the referees - see include/objection.php.
define('USER_TOURNAMENT_FLAG_CHIEF_REFEREE', 0x10);
define('USER_TOURNAMENT_FLAG_VIDEO_REFEREE', 0x20);
define('USER_TOURNAMENT_FLAG_APPEAL_REFEREES', 0x30); // USER_TOURNAMENT_FLAG_CHIEF_REFEREE | USER_TOURNAMENT_FLAG_VIDEO_REFEREE
define('USER_TOURNAMENT_FLAG_NOT_ACCEPTED', 0x80);
define('USER_TOURNAMENT_MANAGER_NOTIFIED', 0x100);
define('USER_TOURNAMENT_NEW_PLAYER_FLAGS', 0x0); // permissions are set in the request parameters

// user-series flags
// 01 - 0x0001 -      1 - perm player
// 02 - 0x0002 -      2 - perm mod
// 03 - 0x0004 -      4 - perm manager
// 04 - 0x0008 -      8 - reserved (not to interfere with user perm flag admin)
// 05 - 0x0010 -     16 - available
// 06 - 0x0020 -     32 - available
// 07 - 0x0040 -     64 - available
// 11 - 0x0400 -   1024 - USER_FLAG_EXHIBITION_PLAYER (excluded from series standings)
// 15 - 0x4000 -  16384 - USER_FLAG_SUBSTITUTE (reserved; set on event and tournament registrations)
define('USER_SERIES_NEW_PLAYER_FLAGS', 0x1); // USER_PERM_PLAYER

// user flags
// 01 - 0x00001 -      1 - reserved (not to interfere with user-club perm flag player)
// 02 - 0x00002 -      2 - reserved (not to interfere with user-club perm flag referee)
// 03 - 0x00004 -      4 - reserved (not to interfere with user-club perm flag manager)
// 04 - 0x00008 -      8 - perm admin
// 05 - 0x00010 -     16 - reserved for future use
// 06 - 0x00020 -     32 - user never logged in so the password is not set. Account is not activated.
// 07 - 0x00040 -     64 - available (was male; the site no longer asks for the gender, alter228 cleared it)
// 08 - 0x00080 -    128 - available
// 09 - 0x00100 -    256 - the daily email of the notifications (see include/notification.php)
// 10 - 0x00200 -    512 - available (was the emails about changes in what the user manages; alter243 joined it with 0x100)
// 11 - 0x00400 -   1024 - immunity
// 12 - 0x00800 -   2048 - the notifications in Telegram, when a chat is linked (users.telegram_id - see include/telegram.php)
// 13 - 0x01000 -   4096 - available
// 14 - 0x02000 -   8192 - available
// 15 - 0x04000 -  16384 - name was changed during registration
// 16 - 0x08000 -  32768 - reserved (not to interfere with user-league perm flag manager)
// 17 - 0x10000 -  65536 - user was imported from another system (for example MWT)
// 18 - 0x20000 - 131072 - red rating needs to be reset.
// 19 - 0x40000 - 262144 - black rating needs to be reset.
// 20 - 0x80000 - 524288 - a flag used in rebuilding ratings for limiting the query. MySQL does not support LIMIT in complicated update queries. This flag is used to simplify the query.
define('USER_FLAG_NO_PASSWORD', 0x20);
define('USER_FLAG_NOTIFY', 0x100);
define('USER_FLAG_TELEGRAM', 0x800);
define('USER_FLAG_IMMUNITY', 0x400);
define('USER_FLAG_NAME_CHANGED', 0x4000);
define('USER_FLAG_IMPORTED', 0x10000);
define('USER_FLAG_RESET_RED_RATING', 0x20000);
define('USER_FLAG_RESET_BLACK_RATING', 0x40000);
define('USER_FLAG_RESET_TMP_RATING', 0x80000);

define('USER_INITIAL_RATING', 1000);

define('NEW_USER_FLAGS', 0x120); // USER_FLAG_NOTIFY | USER_FLAG_NO_PASSWORD

define('INCOMER_FLAGS_EXISTING', 0x80);

define('PERM_OFFICER', 14); // admin, manager or referee
define('PERM_ALL', 0xffffffff);

define('FOR_EVERYONE', 0);
define('FOR_MEMBERS', 1);
define('FOR_MANAGERS', 2);
define('FOR_USER', 3);

define('SESSION_OK', 0);
//define('SESSION_TIMEOUT', 1);
define('SESSION_NO_USER', 2);
define('SESSION_LOGIN_FAILED',3);

define('PHOTOS_DIR', 'pics/photo/');
define('ADDRESS_PICS_DIR', 'pics/address/');
define('USER_PICS_DIR', 'pics/user/');
define('CLUB_PICS_DIR', 'pics/club/');
define('LEAGUE_PICS_DIR', 'pics/league/');
define('ALBUM_PICS_DIR', 'pics/album/');
define('EVENT_PICS_DIR', 'pics/event/');
define('TOURNAMENT_PICS_DIR', 'pics/tournament/');
define('SERIES_PICS_DIR', 'pics/series/');
// The flags of the countries, one file per two letter country code. They are part of the site
// rather than something anybody uploads, which is why they sit in images and not in pics.
define('FLAGS_DIR', 'images/flags/');
define('SOUNDS_DIR', 'sounds/');
// The music the game plays at night: music/<user_id>/<track_id>.<ext>, music/0/ for the common collections. Not
// for the web (music/.htaccess): a track is given out by api/get/music_track.php to those who may hear it.
define('MUSIC_DIR', 'music/');

define('TNAILS_DIR', 'tnails/');
define('ICONS_DIR', 'icons/');
define('SOURCE_DIR', '');
define('PHOTO_ROW_COUNT',6);
define('PHOTO_COL_COUNT',5);

define('ADDRESS_PIC_CODE', 'a');
define('USER_PIC_CODE', 'u');
define('USER_CLUB_PIC_CODE', 'b');
define('USER_EVENT_PIC_CODE', 'v');
define('USER_TOURNAMENT_PIC_CODE', 'o');
define('USER_SERIES_PIC_CODE', 'r');
define('CLUB_PIC_CODE', 'c');
define('LEAGUE_PIC_CODE', 'l');
define('ALBUM_PIC_CODE', 'p');
define('EVENT_PIC_CODE', 'e');
define('TOURNAMENT_PIC_CODE', 't');
define('SERIES_PIC_CODE', 's');
define('PHOTO_CODE', 'h');

define('EVENT_PHOTO_WIDTH', (CONTENT_WIDTH / PHOTO_COL_COUNT - 20));
define('TOURNAMENT_PHOTO_WIDTH', (CONTENT_WIDTH / PHOTO_COL_COUNT - 20));
define('SERIES_PHOTO_WIDTH', (CONTENT_WIDTH / PHOTO_COL_COUNT - 20));
define('TNAIL_WIDTH', 280);
define('TNAIL_HEIGHT', 160);
define('ICON_WIDTH', 70);
define('ICON_HEIGHT', 70);

// How many pictures one object may keep. The slots are numbered 0 to ICON_COUNT - 1; slot 0 is the
// file <id>.png and slot n is <id>-<n>.png. The object's icon column says which of them is the
// current one, or NULL when the object has no picture at all - see include/picture.php.
define('ICON_COUNT', 16);

define('POINTS_ALL', 0);
define('POINTS_RED', 1);
define('POINTS_BLACK', 2);
define('POINTS_CIVIL', 3);
define('POINTS_SHERIFF', 4);
define('POINTS_MAFIA', 5);
define('POINTS_DON', 6);

define('ADVERTS_PAGE_SIZE', 50);
define('EVENTS_PAGE_SIZE', 50);
define('TOURNAMENTS_PAGE_SIZE', 50);
define('SERIES_PAGE_SIZE', 50);
define('CITIES_PAGE_SIZE', 100);
define('COUNTRIES_PAGE_SIZE', 100);
define('CURRENCIES_PAGE_SIZE', 100);
define('USERS_PAGE_SIZE', 100);
define('GAMES_PAGE_SIZE', 100);
define('LOG_PAGE_SIZE', 100);
define('DEFAULT_ROW_COUNT', 20);
define('DEFAULT_COLUMN_COUNT', 5);

// game flags
//  1  - 0x0001 -      1 - the game counts in its event and tournament; a game "out of competition" when not set. Set by hand in the game ("rating": false in its json clears it).
//  2  - 0x0002 -      2 - canceled
//  3  - 0x0004 -      4 - exported from MWT site
//  4  - 0x0008 -      8 - won by a team kick out (ППК) rather than at the table
//  5  - 0x0010 -     16 - rating game: everybody at the table is a rating player. Never set by hand - see update_game_rating_flag() in game_ratings.php.
define('GAME_FLAG_COUNTED', 0x1);
define('GAME_FLAG_CANCELED', 0x2);
define('GAME_FLAG_FIIM', 0x4);
define('GAME_FLAG_TEAM_KICK_OUT', 0x8);
define('GAME_FLAG_RATING', 0x10);

// tournament stream flags - how the between-games screens are drawn at one table
//  1  - 0x0001 -      1 - the dark wall rather than the pale ground a table gets by default
//  2  - 0x0002 -      2 - no ground at all, so the scene behind the source shows through
//  3  - 0x0004 -      4 - the scenes are not switched by the phase of the game at this table
define('STREAM_FLAG_DARK', 0x1);
define('STREAM_FLAG_TRANSPARENT', 0x2);
define('STREAM_FLAG_NO_AUTO_SCENE', 0x4);
// The browser sources of a table leave the OBS they run in alone: no scene is switched,
// neither by the phase of the game nor by anybody pressing a button. Stored the other way
// round, as "do not", so that a table nobody has said anything about goes on as it did.
define('STREAM_FLAG_NO_OBS', 0x20000);

// Whether what this table sends out names the roles. The answer for a table and nothing wider:
// one table of a hall may be shown with the roles while the next is not, which is what a club
// doing a show table beside its ordinary ones wants.
//
// The round and the tournament have an answer of their own - EVENT_FLAG_HIDE_ROLES and
// TOURNAMENT_FLAG_HIDE_ROLES - and it is the default here: a table nobody has said anything
// about follows it, and turning it over up there turns every table over with it. What is
// actually sent is read off the table and nowhere else, so the two can never disagree about a
// table that has been set - see stream_table_hides_roles() and api/get/current_game.php.
define('STREAM_FLAG_HIDE_ROLES', 0x40000);

// Nothing at all shown at this table, by the browser sources that carry the cards over the
// game and by the one that fills the time between games. They are set apart because they are
// separate sources standing in separate scenes: a stream may want the table bare and the
// break screens still running, or the other way about. The source keeps asking after the game
// while it shows nothing, so turning it back on puts up what is happening now.
define('STREAM_FLAG_HIDE_GLYPHS', 0x8);
define('STREAM_FLAG_HIDE_BETWEEN', 0x10);

// And the parts of the cards source, one by one. Stored the other way round from the way they
// are asked about - a set bit hides - so that a table nobody has said anything about shows
// everything, which is what it did before any of these existed.
//
// The source draws two things: the strip along the top and the cards along the bottom. Each has
// a flag of its own and a flag for every part of it. The two answer different questions - the
// first whether that half of the picture is there at all, the second what is in it - and a
// half that is turned off stays set up underneath, so that turning it back on brings back what
// was there rather than an empty strip somebody has to fill in again.
define('STREAM_FLAG_HIDE_TOP', 0x4000);
define('STREAM_FLAG_HIDE_PHASE', 0x20);
define('STREAM_FLAG_HIDE_GAME', 0x40);
define('STREAM_FLAG_HIDE_JUDGE', 0x80);
define('STREAM_FLAG_HIDE_DON_CHECKS', 0x100);
define('STREAM_FLAG_HIDE_SHERIFF_CHECKS', 0x200);
define('STREAM_FLAG_HIDE_NOMINEES', 0x2000);
define('STREAM_FLAG_HIDE_CARDS', 0x8000);
define('STREAM_FLAG_HIDE_VOTES', 0x400);
define('STREAM_FLAG_HIDE_WARNINGS', 0x800);
define('STREAM_FLAG_HIDE_BEST_MOVE', 0x1000);
define('STREAM_FLAG_HIDE_SPEAKER', 0x10000);


// event flags
//  1  - 0x0001 -      1 - event should not be shown in the event list before the end of the event
//  2  - 0x0002 -      2 - event should not be shown in the event list after the end of the event
//  3  - 0x0004 -      4 - canceled
//  4  - 0x0008 -      8 - everyone can referee
//  5  - 0x0010 -     16 - event is finished - all scoring is complete
//  6  - 0x0020 -     32 - not used any more: was "event is for fun, most of the games are non-rating", and never did anything. Whether a game is a rating one comes from its players now (GAME_FLAG_RATING). Saving an event clears it.
//  7  - 0x0040 -     64 - available
//  8  - 0x0080 -    128 - available
//  9  - 0x0100 -    256 - available
//  10 - 0x0200 -    512 - event is pinned to the front page of the site (only site admins can do it)
//  11 - 0x0400 -   1024 - event games are streamed to youtube/twitch
define('EVENT_FLAG_HIDDEN_BEFORE', 0x1);
define('EVENT_FLAG_HIDDEN_AFTER', 0x2);
define('EVENT_FLAG_CANCELED', 0x4);
define('EVENT_FLAG_ALL_CAN_REFEREE', 0x8);
define('EVENT_FLAG_FINISHED', 0x10);
define('EVENT_FLAG_FUN', 0x20);
define('EVENT_FLAG_PINNED', 0x200);
define('EVENT_FLAG_AWARD_MVP', 0x800);
define('EVENT_FLAG_AWARD_RED', 0x1000);
define('EVENT_FLAG_AWARD_SHERIFF', 0x2000);
define('EVENT_FLAG_AWARD_BLACK', 0x4000);
define('EVENT_FLAG_AWARD_DON', 0x8000);
define('EVENT_FLAG_AWARD_NO_SHERIFF_IN_RED', 0x10000);
define('EVENT_FLAG_AWARD_NO_DON_IN_BLACK', 0x20000);
// Keep the roles off the OBS overlays of this event's games. A tournament is usually played in a
// room of its own where the players have no phones, so there the roles can be shown; at an
// ordinary club event the players are sitting with their phones and could simply look them up.
// It is the answer for the whole event, and it can be turned over from the stream settings
// while the games are being played - see api/ops/stream.php.
define('EVENT_FLAG_HIDE_ROLES', 0x40000);
define('EVENT_MASK_HIDDEN', 0x3); // EVENT_FLAG_HIDDEN_BEFORE | EVENT_FLAG_HIDDEN_AFTER
define('EVENT_ADMIN_EDITABLE_MASK', 0x200); // EVENT_FLAG_PINNED
define('EVENT_EDITABLE_MASK', 0x7fa28); // EVENT_FLAG_ALL_CAN_REFEREE | EVENT_FLAG_FUN | EVENT_FLAG_PINNED | EVENT_FLAG_AWARD_MVP | EVENT_FLAG_AWARD_RED | EVENT_FLAG_AWARD_SHERIFF | EVENT_FLAG_AWARD_BLACK | EVENT_FLAG_AWARD_DON | EVENT_FLAG_AWARD_NO_SHERIFF_IN_RED | EVENT_FLAG_AWARD_NO_DON_IN_BLACK | EVENT_FLAG_HIDE_ROLES

// An event is not extended by hand: the games played in it do that. While a game is being played its
// event is not over - every time the game is saved with less than EVENT_GOING_RESERVE left, the end is
// moved to EVENT_GOING_TIME from now, see keep_event_going() in include/event.php.
//
// What keeps it from going on for ever is when a new game may be started: before the end, or within
// EVENT_ALIVE_TIME after it, while the game still offers the event, marked as over. So it ends once
// nobody has played in it for that long. 99.6% of the games of the events that are not tournaments
// start within three hours of the one before. And an event that is not a round never grows past
// EVENT_MAX_DURATION this way, however often it is played in. See is_event_open_for_games().
define('EVENT_ALIVE_TIME', 10800); // 3 hours
define('EVENT_GOING_RESERVE', 1800); // 30 minutes
define('EVENT_GOING_TIME', 3600); // 1 hour
define('EVENT_SOON_TIME', 3600); // the game offers an event this long before it starts, and lets the referee start it early (1 hour)
define('EVENT_NOT_DONE_TIME', 1209600); // event is considered "recent" during this time after being finished (2 weeks)

// The longest an event may last when somebody sets its length by hand. Anything longer is not a
// single sitting but a season, and a season is a long-term tournament, which takes the events of
// the club's ordinary days instead of rounds.
//
// Two exceptions, both deliberate. An event that is already longer stays as it is and may be
// shortened but never grown - see the create and change ops in api/ops/event.php. And a
// round of a tournament that is not long-term follows its tournament, which may run for a week,
// so create_tournament_round() in include/tournament.php is not held to this.
define('EVENT_MAX_DURATION_DAYS', 3);
define('EVENT_MAX_DURATION', EVENT_MAX_DURATION_DAYS * 86400);

// tournament flags
//  1 - 0x00000001 -         1 - how the tournament is entered - see TOURNAMENT_SOURCE_MASK
//  2 - 0x00000002 -         2 - how the tournament is entered
//  3 - 0x00000004 -         4 - how the tournament is entered
//  4 - 0x00000008 -         8 - canceled
//  5 - 0x00000010 -        16 - long term tournament. Like a seasonal club championship.
//  6 - 0x00000020 -        32 - single games from non-tournament events can be assigned to the tournament.
//  7 - 0x00000040 -        64 - tournament is pinned to the front page of the site (only site admins can do it)
//  8 - 0x00000080 -       128 - tournament is finished - all scoring is complete
//  9 - 0x00000100 -       256 - seating extraction from this tournament has been attempted
// 10 - 0x00000200 -       512 - we have no games information about this tournament - scores are entered manually
// 11 - 0x00000400 -      1024 - this tournament has MVP as an award
// 12 - 0x00000800 -      2096 - this tournament has best red as an award
// 13 - 0x00001000 -      4096 - this tournament has best sheriff as an award
// 14 - 0x00002000 -      8192 - this tournament has best black as an award
// 15 - 0x00004000 -     16384 - this tournament has best don as an award
// 16 - 0x00008000 -     32768 - reserved
// 17 - 0x00010000 -     65536 - hide scoring table mask
// 18 - 0x00020000 -    131072 - hide scoring table mask
// 19 - 0x00040000 -    262144 - hide scoring table mask
// 20 - 0x00080000 -    524288 - hide bonus mask
// 21 - 0x00100000 -   1048576 - hide bonus mask
// 22 - 0x00200000 -   2097152 - hide bonus mask
// 23 - 0x00400000 -   4194304 - do not try to calculate number of players - just use what is specified in the db record
// 24 - 0x00800000 -   8388608 - user registration for the tournament is closed. Only a manager can register users.
// 25 - 0x01000000 -  16777216 - games of the tournament are video streamed.
// 26 - 0x02000000 -  33554432 - this is elite tournament. Elite tournaments are the tournaments of the elite series with more than one star. Players get higher rating out of them. 
// 27 - 0x04000000 -  67108864 - do not use sheriff games for best red. 
// 28 - 0x08000000 - 134217728 - do not use don games for best black. 
// 29 - 0x10000000 - 268435456 - hide from the front page of the site. 
define('TOURNAMENT_FLAG_CANCELED', 0x8);
define('TOURNAMENT_FLAG_LONG_TERM', 0x10);
define('TOURNAMENT_FLAG_SINGLE_GAME', 0x20);
define('TOURNAMENT_FLAG_PINNED', 0x40);
define('TOURNAMENT_FLAG_FINISHED', 0x80);
define('TOURNAMENT_FLAG_SEATING_EXTRACTED', 0x100);
define('TOURNAMENT_FLAG_MANUAL_SCORE', 0x200);
define('TOURNAMENT_FLAG_AWARD_MVP', 0x400);
define('TOURNAMENT_FLAG_AWARD_RED', 0x800);
define('TOURNAMENT_FLAG_AWARD_SHERIFF', 0x1000);
define('TOURNAMENT_FLAG_AWARD_BLACK', 0x2000);
define('TOURNAMENT_FLAG_AWARD_DON', 0x4000);
define('TOURNAMENT_FLAG_FORCE_NUM_PLAYERS', 0x400000);
define('TOURNAMENT_FLAG_REGISTRATION_CLOSED', 0x800000);
define('TOURNAMENT_FLAG_ELITE', 0x2000000);
define('TOURNAMENT_FLAG_AWARD_NO_SHERIFF_IN_RED', 0x4000000);
define('TOURNAMENT_FLAG_AWARD_NO_DON_IN_BLACK', 0x8000000);
define('TOURNAMENT_FLAG_HIDE_FROM_MAIN_PAGE', 0x10000000);
// Keep the roles off the OBS overlays, the way EVENT_FLAG_HIDE_ROLES does for one event. A
// tournament hands this down to its rounds: they are created with it, and changing it on the
// tournament sets it the same way on every round the tournament has. Off by default - a
// tournament is played where the players cannot look the roles up.
define('TOURNAMENT_FLAG_HIDE_ROLES', 0x20000000);
define('TOURNAMENT_ADMIN_EDITABLE_MASK', 0x40); // TOURNAMENT_FLAG_PINNED
define('TOURNAMENT_EDITABLE_MASK', 0x3cff7f70); // LONG_TERM | SINGLE_GAME | PINNED | MANUAL_SCORE | AWARD_* | HIDE_MASK_* | FORCE_NUM_PLAYERS | REGISTRATION_CLOSED | AWARD_NO_SHERIFF_IN_RED | AWARD_NO_DON_IN_BLACK | HIDE_FROM_MAIN_PAGE | HIDE_ROLES

// How a tournament is entered, in the lowest three bits of its flags. It is chosen on the first
// tab of the preparation, and it decides what the rest of the tabs are - see
// include/tournament_source.php. A tournament whose table is typed in by hand carries
// TOURNAMENT_FLAG_MANUAL_SCORE as well: that flag is what the scoring, the standings and
// complete_competitions.php read, and the two are kept in step.
//
// These bits are not in TOURNAMENT_EDITABLE_MASK, the way the hiding of the table is not: the form
// that edits a tournament knows nothing about them, and would take them off every time it saved.
// The change op sets them from a parameter of their own and leaves them alone without it.
define('TOURNAMENT_SOURCE_MASK', 0x7);
// Played here: the games are written down on this site, and the seating is made here too.
define('TOURNAMENT_SOURCE_MR', 0);
// Played here, but seated by Mafia World Tour: the seating is imported from there.
define('TOURNAMENT_SOURCE_MWT', 1);
// Not played here at all: only the final table is known, and it is typed in.
define('TOURNAMENT_SOURCE_MANUAL', 2);
// The games are imported from another site, with the players mapped onto the accounts here.
define('TOURNAMENT_SOURCE_IMAFIA', 3);
define('TOURNAMENT_SOURCE_EMO', 4);
// Nobody has said yet. A tournament just created carries this until its manager answers on the
// first tab of the preparation, and until then it has no other tabs: what they would be is
// exactly what is not known. It is not zero on purpose - these bits were free before and read as
// zero in every tournament that already exists, and those are all played here (see
// db/alter238.sql), so zero has to go on meaning that.
define('TOURNAMENT_SOURCE_UNKNOWN', 7);

define('TOURNAMENT_AWARD_MASK', 0x7c00); // AWARD_MVP | AWARD_RED | AWARD_SHERIFF | AWARD_BLACK | AWARD_DON

define('TOURNAMENT_HIDE_TABLE_MASK', 0x70000);
define('TOURNAMENT_HIDE_TABLE_MASK_OFFSET', 16);
define('TOURNAMENT_HIDE_BONUS_MASK', 0x380000);
define('TOURNAMENT_HIDE_BONUS_MASK_OFFSET', 19);
// What the two masks above hold: where the table, or the bonus points, are hidden from until the
// tournament ends. A mode with a round is hidden from the tour of it kept in
// tournaments.hide_table_tour or hide_bonus_tour - 0 for from the start of the round. See
// include/table_hiding.php. The numbers are stored, so they do not follow the order the rounds
// are played in.
define('TOURNAMENT_HIDE_NONE', 0);
define('TOURNAMENT_HIDE_ALL', 1);
define('TOURNAMENT_HIDE_FROM_FINALS', 2);
define('TOURNAMENT_HIDE_FROM_SEMI_FINALS', 3);
define('TOURNAMENT_HIDE_FROM_MAIN_ROUND', 4);
define('TOURNAMENT_HIDE_FROM_QUARTER_FINALS', 5);

// competition places flags
//  1 - 0x0001 -      1 - MVP
//  2 - 0x0002 -      2 - best civilian player (non-sheriff)
//  3 - 0x0004 -      4 - best sheriff
//  4 - 0x0008 -      8 - best red player (civ+sheriff)
//  5 - 0x0010 -     16 - best maf player (non-don)
//  6 - 0x0020 -     32 - best don
//  7 - 0x0040 -     64 - best black player (maf+don)
define('COMPETITION_MVP', 0x1);
define('COMPETITION_BEST_CIV', 0x2);
define('COMPETITION_BEST_SHERIFF', 0x4);
define('COMPETITION_BEST_RED', 0x8);
define('COMPETITION_BEST_MAF', 0x10);
define('COMPETITION_BEST_DON', 0x20);
define('COMPETITION_BEST_BLACK', 0x40);

// series flags
//  1 - 0x0001 -      1 - available
//  2 - 0x0002 -      2 - available
//  3 - 0x0004 -      4 - available
//  4 - 0x0008 -      8 - canceled
//  5 - 0x0010 -     16 - dirty flag - something is changed in series scoring. Tables must be rebuilt.
//  6 - 0x0020 -     32 - series is finished - all scoring is complete
//  7 - 0x0040 -     64 - series is pinned to the front page of the site (only site admins can do it)
//  8 - 0x0080 -    128 - elite flag can be assigned to the series of the elite leagues. Tournaments/subseries of the elite series with more than one star become elite tournaments/series and players get higher rating.
//  9 - 0x0100 -    256 - private - only the people who run the series may enter a tournament or a subseries into it.
// 10 - 0x0200 -    512 - tournaments are played in the series.
// 11 - 0x0400 -   1024 - subseries are played in the series. Neither of the two is the same as tournaments only - see series_plays().
define('SERIES_FLAG_CANCELED', 0x8);
define('SERIES_FLAG_DIRTY',    0x10);
define('SERIES_FLAG_FINISHED', 0x20);
define('SERIES_FLAG_PINNED', 0x40);
define('SERIES_FLAG_ELITE', 0x80);
define('SERIES_FLAG_PRIVATE', 0x100);
define('SERIES_FLAG_PLAYS_TOURNAMENTS', 0x200);
define('SERIES_FLAG_PLAYS_SERIES', 0x400);
define('SERIES_FLAGS_PLAYS_MASK', 0x600); // SERIES_FLAG_PLAYS_TOURNAMENTS | SERIES_FLAG_PLAYS_SERIES
define('NEW_SERIES_FLAGS', 0);
define('SERIES_ADMIN_EDITABLE_MASK', 0x40); // SERIES_FLAG_PINNED
define('SERIES_EDITABLE_MASK', 0x7c0); // SERIES_FLAG_PINNED | SERIES_FLAG_ELITE | SERIES_FLAG_PRIVATE | SERIES_FLAGS_PLAYS_MASK

// series tournament flags
//  1 - 0x0001 -      1 - not payed - shown in the series list as not payed, the results don't count in the series.
define('SERIES_TOURNAMENT_FLAG_NOT_PAYED', 0x1);

// series series flags
//  1 - 0x0001 -      1 - not payed - shown in the parent series list as not payed, the results don't count in the parent series.
define('SERIES_SERIES_FLAG_NOT_PAYED', 0x1);

// address flags
// 1 - 0x0001 -      1 - not used
// 2 - 0x0002 -      2 - generated
// 3 - 0x0004 -      4 - available
// 4 - 0x0008 -      8 - available
// 5 - 0x0010 -     16 - available
define('ADDRESS_FLAG_NOT_USED', 0x1);
define('ADDRESS_FLAG_GENERATED', 0x2);

define('MAILING_WAITING', 0);
define('MAILING_SENDING', 1);
define('MAILING_COMPLETE', 2);

define('MAILING_FLAG_TO_ATTENDED', 2); // when set the mailer notifies the club members who attend the event
define('MAILING_FLAG_TO_DECLINED', 4); // when set the mailer notifies the club members who declined it
define('MAILING_FLAG_TO_DESIDING', 8); // when set the mailer notifies the club members who did not attend or decline yet.
define('MAILING_FLAG_TO_ALL', 14); // Combination of ATTENDED, DECLINED and DECIDING. When set the mailer notifies all members of the club, whatever their role.

define('EVENT_EMAIL_INVITE', 0);
define('EVENT_EMAIL_CANCEL', 1);
define('EVENT_EMAIL_CHANGE_ADDRESS', 2);
define('EVENT_EMAIL_CHANGE_TIME', 3);
define('EVENT_EMAIL_RESTORE', 4);
define('EVENT_EMAIL_COUNT', 5);

// club flags
// 1 - 0x0001 -      1 - closed
// 2 - 0x0002 -      2 - available
// 3 - 0x0004 -      4 - available
// 4 - 0x0008 -      8 - available
define('CLUB_FLAG_CLOSED', 1);
define('NEW_CLUB_FLAGS', 0);

// league flags
// 1 - 0x0001 -      1 - closed
// 2 - 0x0002 -      2 - available
// 3 - 0x0004 -      4 - available
// 4 - 0x0008 -      8 - available
// 5 - 0x0010 -     16 - global league (it used to be called elite). Only admin can create global leagues or assign/remove the global status to/from the leagues. The default rules of a global league are offered to every club, not only to its own - see get_available_rules(). A global league can also have elite series.
define('LEAGUE_FLAG_CLOSED', 0x1);
define('LEAGUE_FLAG_GLOBAL', 0x10);
define('NEW_LEAGUE_FLAGS', 0);
define('LEAGUE_EDITABLE_MASK', 0x10); // LEAGUE_FLAG_GLOBAL

define('CITY_FLAG_NOT_CONFIRMED', 1);
define('COUNTRY_FLAG_NOT_CONFIRMED', 1);

// album flags
// 1 - 0x0001 -      1 - available
// 2 - 0x0002 -      2 - available
// 3 - 0x0004 -      4 - available

// Club/City/Country filter constants
define('CCCF_CLUB', 'L');
define('CCCF_CITY', 'I');
define('CCCF_COUNTRY', 'O');

define('CCCF_ALL', -1);
define('CCCF_MY', 0);

define('CCCF_NO_CLUBS', 0x0001);
define('CCCF_NO_CITIES', 0x0002);
define('CCCF_NO_COUNTRIES', 0x0004);
define('CCCF_NO_ALL', 0x0008);
define('CCCF_NO_MY_CLUBS', 0x0010);
//define('CCCF_NO_MY_CITY', 0x0020);
//define('CCCF_NO_MY_COUNTRY', 0x0040);

define('EMAIL_EXPIRATION_TIME', 1209600); // two weeks

define('VIDEO_TYPE_NONE', -1);
define('VIDEO_TYPE_GAME', 0);
define('VIDEO_TYPE_LEARNING', 1);
define('VIDEO_TYPE_AWARD', 2);
define('VIDEO_TYPE_PARTY', 3);
define('VIDEO_TYPE_CUSTOM', 4);
define('VIDEO_TYPE_MIN', 0);
define('VIDEO_TYPE_MAX', 4);

// Where in the recording the video starts was worked out by the site rather than typed in by a
// person - see include/broadcast.php. Such a time may be moved when a person corrects another
// game of the same recording; a time somebody set themselves never is.
define('VIDEO_FLAG_AUTO_TIME', 0x0001);

define('TOURNAMENT_INVITATION_STATUS_NO_RESPONCE', 0);
define('TOURNAMENT_INVITATION_STATUS_ACCEPTED', 1);
define('TOURNAMENT_INVITATION_STATUS_DECLINED', 2);

function set_flag($flags, $flag, $value)
{
	if ($value)
	{
		return $flags | $flag;
	}
	return $flags & ~$flag;
}

define('UPLOAD_LOGO_MAX_SIZE', 2097152);
define('UPLOAD_SOUND_MAX_SIZE', 2097152);
define('UPLOAD_PHOTO_MAX_SIZE', 2097152);
// The music of the night - see include/music.php. A track goes up in pieces of MUSIC_CHUNK_SIZE, whatever the
// limits of PHP on the server; a user has MUSIC_USER_QUOTA for all of their collections. The common collections
// of the administrators have no quota.
define('MUSIC_TRACK_MAX_SIZE', 31457280); // 30 MB
define('MUSIC_USER_QUOTA', 314572800); // 300 MB
define('MUSIC_CHUNK_SIZE', 1048576); // 1 MB

define('ROLE_CIVILIAN', 0);
define('ROLE_SHERIFF', 1);
define('ROLE_MAFIA', 2);
define('ROLE_DON', 3);

define('KILL_TYPE_SURVIVED', 0);
define('KILL_TYPE_DAY', 1);
define('KILL_TYPE_NIGHT', 2);
define('KILL_TYPE_WARNINGS', 3);
define('KILL_TYPE_GIVE_UP', 4);
define('KILL_TYPE_KICK_OUT', 5);
define('KILL_TYPE_TEAM_KICK_OUT', 6);
// Leaving over the second technical foul. Games written down before this went into the warnings
// counter with the fourth-warning deaths, and are left there: nothing is recounted.
define('KILL_TYPE_TECH_FOULS', 7);

define('BROADCAST_STATUS_NOT_STARTED', 0);
define('BROADCAST_STATUS_STARTED', 1);
define('BROADCAST_STATUS_ENDED', 2);

define('GAME_RESULT_TOWN', 1);
define('GAME_RESULT_MAFIA', 2);
define('GAME_RESULT_TIE', 3);

// The test game of a table: played on its game screen like any other, any time, before the event
// as well, so that the broadcast of the table can be set up on it - the sources of OBS Studio show
// it as they show every game being played. It lives in current_games under this number, which no
// game of a table has - they start from 1 - and nothing of it is ever written down: finished, it is
// simply dropped. See the ops get_current and create in api/ops/game.php and Game::create().
//
// It is there for setting a broadcast up and for nothing else, so it does not outlive that. Its
// start_time is the moment it was opened, and TEST_GAME_LIFETIME after that it is over: the
// broadcast no longer sees it, a save is refused, and opening it again opens a new one. Opening a
// game of the table ends it too - the table is playing for real then. See current_game_alive_sql()
// in include/game.php.
define('GAME_NUM_TEST', 0);
define('TEST_GAME_LIFETIME', 3 * 60 * 60);

define('MAIN_ADMIN_ID', 1);

// define('GAME_SETTINGS_SIMPLIFIED_CLIENT', 0x1); // not used now. It is set for some users, though.
define('GAME_SETTINGS_START_TIMER', 0x2);
define('GAME_SETTINGS_CHANGE_ROLES_IN_ARRANGEMENT', 0x4);
define('GAME_SETTINGS_NO_BLINKING', 0x8);
define('GAME_SETTINGS_RANDOMIZE_SEATING', 0x10);
// In the voting of day 0, the first vote for a nominee is the voter's alone. Without it, the four
// players after the voter are marked too, which is how it always worked - so it is the refusal
// that is stored, and every referee who has never opened the settings keeps it. Some old rows had
// this bit set from long before it meant anything - db/alter235.sql clears them.
define('GAME_SETTINGS_SINGLE_VOTE_DAY0', 0x20);
// The music of the night is started and stopped by the referee only: the game does not turn it on when the night or
// a pause comes, nor off when it is over - see js/src/game-music.js. Stored as the refusal for the same reason as
// GAME_SETTINGS_SINGLE_VOTE_DAY0: the game has always done it by itself.
define('GAME_SETTINGS_MUSIC_BY_HAND', 0x40);
define('GAME_SETTINGS_EDITABLE_MASK', 0x7e); // GAME_SETTINGS_START_TIMER | GAME_SETTINGS_CHANGE_ROLES_IN_ARRANGEMENT | GAME_SETTINGS_NO_BLINKING | GAME_SETTINGS_RANDOMIZE_SEATING | GAME_SETTINGS_SINGLE_VOTE_DAY0 | GAME_SETTINGS_MUSIC_BY_HAND

define('UPDATE_FLAG_EVENT', 1);
define('UPDATE_FLAG_TOURNAMENT', 2);
define('UPDATE_FLAG_CLUB', 4);
?>
