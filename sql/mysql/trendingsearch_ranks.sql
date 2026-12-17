CREATE TABLE /*_*/trendingsearch_ranks (
  tsr_period BIGINT NOT NULL,
  tsr_profile VARBINARY(64) NOT NULL,
  tsr_page_ids BLOB NOT NULL,
  PRIMARY KEY (tsr_period, tsr_profile)
) /*$wgDBTableOptions*/;
