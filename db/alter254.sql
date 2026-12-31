-- The music the game plays at night - see js/src/game-music.js. A collection of a user is heard by that user
-- only; a collection of nobody (user_id NULL) is a common one: the administrators keep it, with music that is
-- free to play, and everybody can pick it. The files are in music/<user_id>/<track_id>.<ext> (music/0/ for the
-- common ones), given out by api/get/music_track.php to those who may hear them.
CREATE TABLE music_collections (
  id INT(11) NOT NULL AUTO_INCREMENT,
  user_id INT(11) NULL DEFAULT NULL,
  name VARCHAR(128) NOT NULL,
  PRIMARY KEY (id),
  KEY user_id (user_id),
  CONSTRAINT music_collection_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- A track of a collection: its name (the name of the file it came from), the extension of the file, its size
-- in bytes, how long it plays in seconds (0 - unknown: the browser that uploaded it could not play it) and its
-- place in the collection.
CREATE TABLE music_tracks (
  id INT(11) NOT NULL AUTO_INCREMENT,
  collection_id INT(11) NOT NULL,
  name VARCHAR(256) NOT NULL,
  ext VARCHAR(8) NOT NULL,
  size INT(11) NOT NULL,
  duration INT(11) NOT NULL DEFAULT 0,
  position INT(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY collection_id (collection_id, position),
  CONSTRAINT music_track_collection FOREIGN KEY (collection_id) REFERENCES music_collections (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- The collection the game of the user plays at night. NULL - no music.
ALTER TABLE game_settings ADD COLUMN music_collection_id INT(11) NULL DEFAULT NULL, ADD KEY music_collection_id (music_collection_id),
  ADD CONSTRAINT game_settings_music FOREIGN KEY (music_collection_id) REFERENCES music_collections (id) ON DELETE SET NULL;
