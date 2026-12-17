CREATE TABLE /*_*/trendingsearch_hits (
  tsh_time BIGINT NOT NULL,
  tsh_page INTEGER NOT NULL,
  tsh_count BIGINT NOT NULL,
  PRIMARY KEY (tsh_time, tsh_page)
);
