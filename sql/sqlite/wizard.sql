-- exppackagestats: setup wizard reports (expPackageStatsWizardStore). No address, host name or user agent is stored.
CREATE TABLE IF NOT EXISTS exppackagestats_wizard_run (
  run_id CHAR(32) NOT NULL PRIMARY KEY,
  day CHAR(10) NOT NULL,
  created INTEGER NOT NULL DEFAULT 0,
  updated INTEGER NOT NULL DEFAULT 0,
  version VARCHAR(32) NOT NULL DEFAULT '',
  php VARCHAR(5) NOT NULL DEFAULT '',
  db VARCHAR(16) NOT NULL DEFAULT '',
  kind VARCHAR(10) NOT NULL DEFAULT '',
  viewed INTEGER NOT NULL DEFAULT 0,
  done INTEGER NOT NULL DEFAULT 0,
  max_step SMALLINT NOT NULL DEFAULT 0,
  outcome VARCHAR(8) NOT NULL DEFAULT '',
  via SMALLINT NOT NULL DEFAULT 0,
  events INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS exppackagestats_wizard_run_day ON exppackagestats_wizard_run (day);
CREATE INDEX IF NOT EXISTS exppackagestats_wizard_run_created ON exppackagestats_wizard_run (created);
CREATE INDEX IF NOT EXISTS exppackagestats_wizard_run_updated ON exppackagestats_wizard_run (updated);
CREATE TABLE IF NOT EXISTS exppackagestats_wizard_daily (
  day CHAR(10) NOT NULL,
  version VARCHAR(32) NOT NULL,
  class VARCHAR(10) NOT NULL,
  runs INTEGER NOT NULL DEFAULT 0,
  both_ INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (day, version, class)
);
