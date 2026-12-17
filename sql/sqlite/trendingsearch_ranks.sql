CREATE TABLE /*_*/trendingsearch_ranks (
  tsr_period INTEGER NOT NULL,
  tsr_profile TEXT NOT NULL,
  tsr_page_ids TEXT NOT NULL,
  PRIMARY KEY (tsr_period, tsr_profile)
);
