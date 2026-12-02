-- The site no longer asks for the gender: the bit 0x40 that kept it is cleared, in the users and in the
-- event incomers, who were given the flags of the user they came from.
UPDATE users SET flags = flags & ~0x40 WHERE (flags & 0x40) <> 0;
UPDATE event_incomers SET flags = flags & ~0x40 WHERE (flags & 0x40) <> 0;
