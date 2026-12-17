CREATE TABLE /*_*/trendingsearch_hits (
  tsh_time BIGINT NOT NULL,
  tsh_page INT UNSIGNED NOT NULL,
  tsh_count INT UNSIGNED NOT NULL,
  PRIMARY KEY (tsh_time, tsh_page)
) /*$wgDBTableOptions*/;
