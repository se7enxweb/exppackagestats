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
  channel VARCHAR(10) NOT NULL DEFAULT 'wizard',
  auto INTEGER NOT NULL DEFAULT 0,
  internal SMALLINT NOT NULL DEFAULT 0,
  via SMALLINT NOT NULL DEFAULT 0,
  events INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS exppackagestats_wizard_run_day ON exppackagestats_wizard_run (day);
CREATE INDEX IF NOT EXISTS exppackagestats_wizard_run_created ON exppackagestats_wizard_run (created);
CREATE INDEX IF NOT EXISTS exppackagestats_wizard_run_updated ON exppackagestats_wizard_run (updated);
CREATE TABLE IF NOT EXISTS exppackagestats_wizard_day (
  day CHAR(10) NOT NULL,
  version VARCHAR(32) NOT NULL,
  channel VARCHAR(10) NOT NULL,
  internal SMALLINT NOT NULL DEFAULT 0,
  class VARCHAR(10) NOT NULL,
  runs INTEGER NOT NULL DEFAULT 0,
  both_ INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (day, version, channel, internal, class)
);
CREATE TABLE IF NOT EXISTS exppackagestats_upgrade_run (
  run_id CHAR(32) NOT NULL PRIMARY KEY,
  day CHAR(10) NOT NULL,
  created INTEGER NOT NULL DEFAULT 0,
  updated INTEGER NOT NULL DEFAULT 0,
  from_version VARCHAR(32) NOT NULL DEFAULT '',
  to_version VARCHAR(32) NOT NULL DEFAULT '',
  php VARCHAR(5) NOT NULL DEFAULT '',
  db VARCHAR(16) NOT NULL DEFAULT '',
  channel VARCHAR(10) NOT NULL DEFAULT 'cli',
  internal SMALLINT NOT NULL DEFAULT 0,
  outcome VARCHAR(8) NOT NULL DEFAULT '',
  via SMALLINT NOT NULL DEFAULT 0,
  events INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS exppackagestats_upgrade_run_day ON exppackagestats_upgrade_run (day);
CREATE INDEX IF NOT EXISTS exppackagestats_upgrade_run_created ON exppackagestats_upgrade_run (created);
CREATE TABLE IF NOT EXISTS exppackagestats_upgrade_month (
  month CHAR(7) NOT NULL,
  from_version VARCHAR(32) NOT NULL,
  to_version VARCHAR(32) NOT NULL,
  channel VARCHAR(10) NOT NULL,
  internal SMALLINT NOT NULL DEFAULT 0,
  ok INTEGER NOT NULL DEFAULT 0,
  failed INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (month, from_version, to_version, channel, internal)
);
