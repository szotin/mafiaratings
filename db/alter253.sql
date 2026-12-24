-- The address of the club that the forms of a new event and of a new tournament offer first. NULL - the club has
-- none; it is chosen in the settings of the club, or by the checkbox under the address of those forms. An address
-- marked as not used stops being the default - see api/ops/address.php.
ALTER TABLE clubs ADD COLUMN address_id INT(11) NULL DEFAULT NULL, ADD KEY address_id (address_id), ADD CONSTRAINT club_address FOREIGN KEY (address_id) REFERENCES addresses (id);
