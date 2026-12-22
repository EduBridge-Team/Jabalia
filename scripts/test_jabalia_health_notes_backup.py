"""Safety checks for the Jabalia health notes backup and restore scripts.

Docker is replaced by a fake; no real container, database or volume is touched.
All data is synthetic.
"""
from datetime import datetime, timedelta, timezone
import hashlib
import os
from pathlib import Path
import stat
import subprocess
import tarfile
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[1]
BACKUP = ROOT / "deploy/jabalia-health-notes-backup.sh"
RESTORE = ROOT / "deploy/jabalia-health-notes-restore.sh"

FAKE_DOCKER = r'''#!/bin/bash
set -eu
printf '%s\n' "$*" >> "$TEST_DOCKER_LOG"
args="$*"
case "$args" in
  *".State.Running"*) echo true ;;
  *".Mounts"*) echo "${TEST_MOUNT:-volume:edubridge-jabalia_edubridge-jabalia-health-notes}" ;;
  *"pg_restore --list"*) cat >/dev/null; printf '%b' "${TEST_LISTING:-}" ;;
  *"pg_dump"*) printf -- '-- synthetic data-only dump\n-- PostgreSQL database dump complete\n' ;;
  *"count(*)"*) echo "${TEST_ROWS:-0}" ;;
  *"SELECT locked"*) echo t ;;
  *"find "*) echo "${TEST_FILES:-0}" ;;
  *"--single-transaction"*) cat > "$TEST_RESTORED_SQL" ;;
  cp\ *)
    src="$2"; dest="$3"
    if [[ "$src" == *:* ]]; then mkdir -p "$dest"; printf 'synthetic' > "$dest/file-1.png"; fi
    ;;
esac
exit 0
'''


class HealthNotesBackupTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.root = Path(self.temp.name)
        (self.root / "bin").mkdir()
        docker = self.root / "bin/docker"
        docker.write_text(FAKE_DOCKER)
        docker.chmod(0o755)
        self.dest = self.root / "health-backups"
        self.env = {
            **os.environ,
            "HOME": str(self.root),
            "PATH": f"{self.root / 'bin'}:{os.environ['PATH']}",
            "TEST_DOCKER_LOG": str(self.root / "docker.log"),
            "TEST_RESTORED_SQL": str(self.root / "restored.sql"),
            "JABALIA_HEALTH_BACKUP_DIR": str(self.dest),
        }

    def tearDown(self):
        self.temp.cleanup()

    def run_script(self, script, *args, **env):
        return subprocess.run(["bash", str(script), *args], env={**self.env, **env},
                              capture_output=True, text=True, timeout=60)

    def archive_named(self, captured: datetime) -> Path:
        self.dest.mkdir(exist_ok=True)
        path = self.dest / f"jabalia-health-notes-{captured.strftime('%Y%m%dT%H%M%SZ')}.tar.gz"
        path.write_bytes(b"synthetic")
        Path(str(path) + ".sha256").write_text("synthetic")
        return path

    def test_prune_expires_archives_thirty_days_after_capture(self):
        now = datetime.now(timezone.utc)
        expired = self.archive_named(now - timedelta(days=30, minutes=1))
        older = self.archive_named(now - timedelta(days=45))
        kept = self.archive_named(now - timedelta(days=29, hours=23))
        unexpected = self.dest / "jabalia-health-notes-latest.tar.gz"
        unexpected.write_bytes(b"synthetic")
        result = self.run_script(BACKUP, "prune")
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn("Expired health archives removed: 2", result.stdout)
        self.assertFalse(expired.exists())
        self.assertFalse(Path(str(expired) + ".sha256").exists())
        self.assertFalse(older.exists())
        self.assertTrue(kept.exists())
        self.assertTrue(unexpected.exists())

    def test_refuses_long_retention_destinations(self):
        for destination in (self.root / "jabalia-backups/health", self.root / "jabalia-private-file-backups"):
            result = self.run_script(BACKUP, "prune", JABALIA_HEALTH_BACKUP_DIR=str(destination))
            self.assertEqual(result.returncode, 3)
            self.assertIn("long-retention", result.stderr)

    def test_refuses_attachments_outside_the_dedicated_volume(self):
        result = self.run_script(BACKUP, "preflight", TEST_MOUNT="volume:edubridge-jabalia-private-uploads")
        self.assertEqual(result.returncode, 3)
        self.assertIn("dedicated", result.stderr)

    def test_preflight_rejects_an_ordinary_dump_holding_health_rows(self):
        dump = self.root / "ordinary.dump"
        dump.write_bytes(b"synthetic")
        bad = "123; 0 16400 TABLE DATA public jabalia_health_notes owner\\n"
        result = self.run_script(BACKUP, "preflight", str(dump), TEST_LISTING=bad)
        self.assertEqual(result.returncode, 4)
        self.assertIn("--exclude-table-data=jabalia_health_notes", result.stderr)
        good = "120; 1259 16390 TABLE public jabalia_health_notes owner\\n124; 0 16410 TABLE DATA public jabalia_health_note_events owner\\n"
        result = self.run_script(BACKUP, "preflight", str(dump), TEST_LISTING=good)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn("no health note rows", result.stdout)

    def test_backup_writes_a_private_locked_archive_and_prunes(self):
        expired = self.archive_named(datetime.now(timezone.utc) - timedelta(days=31))
        result = self.run_script(BACKUP, "backup")
        self.assertEqual(result.returncode, 0, result.stderr)
        archives = sorted(self.dest.glob("jabalia-health-notes-*.tar.gz"))
        self.assertEqual(len(archives), 1)
        self.assertFalse(expired.exists())
        archive = archives[0]
        self.assertEqual(stat.S_IMODE(archive.stat().st_mode), 0o600)
        self.assertEqual(stat.S_IMODE(self.dest.stat().st_mode), 0o700)
        with tarfile.open(archive) as tf:
            names = tf.getnames()
            sql = tf.extractfile("backup/notes.sql").read().decode()
        self.assertIn("backup/files/file-1.png", names)
        self.assertIn("locked_reason = 'restored_backup'", sql.splitlines()[-2] + sql.splitlines()[-1])
        log = (self.root / "docker.log").read_text()
        self.assertIn("--data-only", log)
        self.assertIn("--table=jabalia_health_notes", log)
        self.assertIn("--table=jabalia_health_note_attachments", log)
        self.assertNotIn("jabalia_health_note_events", log)

    def make_restore_archive(self) -> Path:
        self.assertEqual(self.run_script(BACKUP, "backup").returncode, 0)
        return sorted(self.dest.glob("jabalia-health-notes-*.tar.gz"))[0]

    def test_restore_requires_confirmation_and_refuses_to_merge(self):
        archive = self.make_restore_archive()
        self.assertEqual(self.run_script(RESTORE, str(archive)).returncode, 2)
        result = self.run_script(RESTORE, str(archive), "--confirm-restore", TEST_ROWS="3")
        self.assertEqual(result.returncode, 4)
        self.assertIn("not empty", result.stderr)
        result = self.run_script(RESTORE, str(archive), "--confirm-restore", TEST_FILES="2")
        self.assertEqual(result.returncode, 4)
        self.assertFalse((self.root / "restored.sql").exists())

    def test_restore_rejects_a_modified_archive(self):
        archive = self.make_restore_archive()
        archive.write_bytes(archive.read_bytes() + b"x")
        result = self.run_script(RESTORE, str(archive), "--confirm-restore")
        self.assertNotEqual(result.returncode, 0)
        self.assertFalse((self.root / "restored.sql").exists())

    def test_restore_locks_and_advances_sequences(self):
        archive = self.make_restore_archive()
        result = self.run_script(RESTORE, str(archive), "--confirm-restore")
        self.assertEqual(result.returncode, 0, result.stderr)
        sql = (self.root / "restored.sql").read_text()
        self.assertLess(sql.index("locked = true"), sql.index("setval"))
        self.assertIn("max(note_id)", sql)
        self.assertIn("max(attachment_id)", sql)
        self.assertIn("jabalia:health-notes:reconcile", result.stdout)
        self.assertIn("chown -R www-data:www-data", (self.root / "docker.log").read_text())


if __name__ == "__main__":
    unittest.main()
