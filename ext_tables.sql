#
# Additional AI transparency columns on FAL file metadata.
# TYPO3 merges this partial definition into the real sys_file_metadata schema.
#
CREATE TABLE sys_file_metadata (
	ai_status int(11) DEFAULT '-1' NOT NULL,
	ai_tool varchar(255) DEFAULT '' NOT NULL,
	ai_description text
);
