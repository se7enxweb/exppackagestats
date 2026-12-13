-- exppackagestats: setup wizard reports (expPackageStatsWizardStore). No address, host name or user agent is stored.
CREATE TABLE IF NOT EXISTS exppackagestats_wizard_run (
  run_id CHAR(32) NOT NULL,
  day CHAR(10) NOT NULL,
  created INT NOT NULL DEFAULT 0,
  updated INT NOT NULL DEFAULT 0,
  version VARCHAR(32) NOT NULL DEFAULT '',
  php VARCHAR(5) NOT NULL DEFAULT '',
  db VARCHAR(16) NOT NULL DEFAULT '',
  kind VARCHAR(10) NOT NULL DEFAULT '',
  viewed INT NOT NULL DEFAULT 0,
  done INT NOT NULL DEFAULT 0,
  max_step SMALLINT NOT NULL DEFAULT 0,
  outcome VARCHAR(8) NOT NULL DEFAULT '',
  channel VARCHAR(10) NOT NULL DEFAULT 'wizard',
  auto INT NOT NULL DEFAULT 0,
  internal SMALLINT NOT NULL DEFAULT 0,
  via SMALLINT NOT NULL DEFAULT 0,
  events INT NOT NULL DEFAULT 0,
  PRIMARY KEY (run_id),
  KEY exppackagestats_wizard_run_day (day),
  KEY exppackagestats_wizard_run_created (created),
  KEY exppackagestats_wizard_run_updated (updated)
) ENGINE=InnoDB DEFAULT CHARSET=ascii;
CREATE TABLE IF NOT EXISTS exppackagestats_wizard_day (
  day CHAR(10) NOT NULL,
  version VARCHAR(32) NOT NULL,
  channel VARCHAR(10) NOT NULL,
  internal SMALLINT NOT NULL DEFAULT 0,
  class VARCHAR(10) NOT NULL,
  runs INT NOT NULL DEFAULT 0,
  both_ INT NOT NULL DEFAULT 0,
  PRIMARY KEY (day, version, channel, internal, class)
) ENGINE=InnoDB DEFAULT CHARSET=ascii;
CREATE TABLE IF NOT EXISTS exppackagestats_upgrade_run (
  run_id CHAR(32) NOT NULL,
  day CHAR(10) NOT NULL,
  created INT NOT NULL DEFAULT 0,
  updated INT NOT NULL DEFAULT 0,
  from_version VARCHAR(32) NOT NULL DEFAULT '',
  to_version VARCHAR(32) NOT NULL DEFAULT '',
  php VARCHAR(5) NOT NULL DEFAULT '',
  db VARCHAR(16) NOT NULL DEFAULT '',
  channel VARCHAR(10) NOT NULL DEFAULT 'cli',
  internal SMALLINT NOT NULL DEFAULT 0,
  outcome VARCHAR(8) NOT NULL DEFAULT '',
  via SMALLINT NOT NULL DEFAULT 0,
  events INT NOT NULL DEFAULT 0,
  PRIMARY KEY (run_id),
  KEY exppackagestats_upgrade_run_day (day),
  KEY exppackagestats_upgrade_run_created (created)
) ENGINE=InnoDB DEFAULT CHARSET=ascii;
CREATE TABLE IF NOT EXISTS exppackagestats_upgrade_month (
  month CHAR(7) NOT NULL,
  from_version VARCHAR(32) NOT NULL,
  to_version VARCHAR(32) NOT NULL,
  channel VARCHAR(10) NOT NULL,
  internal SMALLINT NOT NULL DEFAULT 0,
  ok INT NOT NULL DEFAULT 0,
  failed INT NOT NULL DEFAULT 0,
  PRIMARY KEY (month, from_version, to_version, channel, internal)
) ENGINE=InnoDB DEFAULT CHARSET=ascii;
