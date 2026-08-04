#
# Additional AI transparency columns on FAL file metadata.
# TYPO3 merges this partial definition into the real sys_file_metadata schema.
#
CREATE TABLE sys_file_metadata (
	ai_status int(11) DEFAULT '-1' NOT NULL,
	ai_tool varchar(255) DEFAULT '' NOT NULL,
	ai_description text,
	ai_confidence int(11) DEFAULT '0' NOT NULL,
	ai_has_c2pa tinyint(4) DEFAULT '0' NOT NULL,
	ai_c2pa_verified tinyint(4) DEFAULT '0' NOT NULL,
	ai_detection_source varchar(32) DEFAULT '' NOT NULL
);
