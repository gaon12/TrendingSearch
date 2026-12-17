CREATE TABLE /*_*/trendingsearch_hits (
  tsh_time INTEGER NOT NULL,
  tsh_page INTEGER NOT NULL,
  tsh_count INTEGER NOT NULL,
  PRIMARY KEY (tsh_time, tsh_page)
);
