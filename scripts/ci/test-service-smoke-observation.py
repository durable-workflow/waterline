"""Inert probe-return vectors; no PHP, package, Docker or cache effect runs.

Transport/ownership/profile checks have their own controls. This suite supplies
only synthetic role results to test graph sealing and phase causality.
"""

import base64
import copy
from dataclasses import replace
import hashlib
import json
import re
from pathlib import Path
import subprocess
import sys
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent))
import service_smoke_observation as observation
import waterline_release_identity as identity


ROOT = Path(__file__).resolve().parents[2]


class InertRole:
    def __init__(self, role, reports):
        self.role = role
        self.run = "waterline-service-" + "4" * 32
        self.image = "sha256:" + "3" * 64
        self.identifier = ("1" if role == "metadata" else "2") * 64
        self.network = None if role == "metadata" else "5" * 64
        self.reports = copy.deepcopy(reports)
        self.commands = []
        self.launch = {"Entrypoint": ["/usr/local/bin/php"], "Cmd": ["-n", "/dev/stdin", "metadata"]}
        self.state = {"OOMKilled": False, "Status": "exited" if role == "metadata" else "running", "ExitCode": 0}
        self.code = 0
        self.stderr = b""

    def inspect(self, _transport):
        return {"Config": self.launch, "State": self.state}

    def command(self, _transport, verb, arguments, **options):
        mode = "metadata" if verb == "start" else arguments[2]
        self.commands.append({"mode": mode, "arguments": arguments, **options})
        report = self.reports.pop(0)
        raw = report if isinstance(report, bytes) else json.dumps(report).encode()
        return subprocess.CompletedProcess([], self.code, raw, self.stderr)


class ObservationTest(unittest.TestCase):
    def setUp(self):
        # No effective container is represented by this fixture. Delegated
        # profile validation is independently tested in the resource suite.
        guard = patch.object(observation, "validate_profile")
        guard.start()
        self.addCleanup(guard.stop)
        wrapper = (ROOT / "scripts/ci/service-mode-image-smoke.sh").read_bytes()
        self.program = wrapper.split(b"cat <<'WATERLINE_CURRENT_RUNTIME_PHP'\n", 1)[1].split(
            b"WATERLINE_CURRENT_RUNTIME_PHP\n}", 1,
        )[0]
        self.lock = (ROOT / "standalone/composer.lock").read_bytes()
        self.installed = {"dev": False, "dev-package-names": [], "packages": json.loads(self.lock)["packages"]}
        self.installed_raw = json.dumps(self.installed).encode()
        self.installed_sha = observation.digest(self.installed_raw)
        self.ini = {key: "" for key in observation.INI_KEYS}
        self.ini["memory_limit"] = "128M"
        self.ini["include_path"] = ".:/usr/local/lib/php"
        self.classes = {name: {"path": path, "sha256": hashlib.sha256(name.encode()).hexdigest()}
                        for name, path in observation.CLASSES.items()}
        self.source_classes = {name: data["sha256"] for name, data in self.classes.items()
                               if name.startswith("Waterline\\")}
        self.routes = [{"methods": ["GET", "HEAD"], "uri": "waterline/running", "domain": None,
                        "name": "waterline.running", "action": "Controller@index", "middleware": ["web"],
                        "wheres": {}, "defaults": {"value": 1}, "binding_fields": {}, "scoped_bindings": False}]

    def test_probe_and_observer_use_the_same_reviewed_locks(self):
        lock_constant = self.program.split(b"const REVIEWED_LOCK_SHA256 = [\n", 1)[1].split(b"\n];", 1)[0]
        php_locks = {match.decode("ascii") for match in re.findall(rb"'([0-9a-f]{64})'", lock_constant)}
        self.assertSetEqual(observation.REVIEWED_LOCK_SHA256, php_locks)
        self.assertIn(observation.digest(self.lock), php_locks)

    def cache(self, present):
        return {"path": observation.CACHE_PATH, "present": present, "bytes": 128 if present else 0,
                "sha256": "6" * 64 if present else None}

    def base(self, mode):
        metadata = mode == "metadata"
        return {"schema": observation.SCHEMA, "mode": mode, "php_version": "8.3.37", "php_int_size": 8,
                "php_binary": "/usr/local/bin/php", "effective_uid": 1000 if metadata else 82,
                "ini_loaded_file": None, "ini_scanned_files": None, "ini_before": copy.deepcopy(self.ini),
                "ini_after": copy.deepcopy(self.ini), "lock_sha256": observation.LOCK_SHA256,
                "installed_sha256": self.installed_sha}

    def metadata_report(self, installed=None):
        raw = self.installed_raw if installed is None else json.dumps(installed).encode()
        return {**self.base("metadata"), "lock_base64": base64.b64encode(self.lock).decode(),
                "installed_base64": base64.b64encode(raw).decode(), "installed_sha256": observation.digest(raw),
                "cache": self.cache(False)}

    def verified(self):
        role = InertRole("metadata", [self.metadata_report()])
        return observation.verify_metadata(None, role, self.program, self.lock)

    def phase_reports(self):
        reports = []
        for mode, present in [("clear-before", False), ("inventory", False), ("cache-build", True),
                              ("inventory", True), ("clear-after", False), ("inventory", False)]:
            report = {**self.base(mode), "classes": copy.deepcopy(self.classes), "cache": self.cache(present)}
            report["ini_after"]["include_path"] = ":".join(
                (*observation.COMPOSER_INCLUDE_PATHS, observation.INITIAL_INCLUDE_PATH))
            report.update({"routes": copy.deepcopy(self.routes)} if mode == "inventory" else {
                "command": "route:cache" if mode == "cache-build" else "route:clear", "exit_status": 0,
            })
            reports.append(report)
        return reports

    def exercise(self, phase, role):
        self.exercised.append((phase, role.identifier))
        return {"scope": "synthetic-callback-only", "phase": phase}

    def phases(self, reports=None, metadata=None, source_classes=None):
        role = InertRole("application", self.phase_reports() if reports is None else reports)
        self.exercised = []
        result = observation.cache_phases(None, role, self.program, metadata or self.verified(),
                                          self.source_classes if source_classes is None else source_classes, self.exercise)
        return role, result

    def test_actual_callable_representation_and_complete_graph_are_bound(self):
        metadata = self.verified()
        self.assertEqual(self.lock, metadata.lock)
        self.assertEqual(self.installed_raw, metadata.installed)
        self.assertEqual(self.installed_sha, metadata.installed_sha256)
        self.assertEqual(79, len(json.loads(metadata.installed)["packages"]))

    def refused_probe(self, stderr, code=1):
        role = InertRole("application", [b"private-observed-stdout"])
        role.code, role.stderr = code, stderr
        with self.assertRaises(observation.ObservationError) as caught:
            observation.captured_report(None, role, self.program, "clear-before", installed_sha256=self.installed_sha)
        return str(caught.exception)

    def test_failed_probe_retains_closed_mode_class_and_stream_identity(self):
        stderr = (b'{"mode":"clear-before","error_class":"ErrorException",'
                  b'"origin":{"filename_sha256":null,"line":0,"severity":2}}\n')
        message = self.refused_probe(stderr)
        self.assertIn('"mode":"clear-before"', message)
        report = json.loads(message.split(": ", 1)[1])
        self.assertEqual("waterline.ordinary-probe-refusal/v1", report["schema"])
        self.assertEqual(1, report["returncode"])
        self.assertEqual("ErrorException", report["php_error_class"])
        self.assertEqual({"filename_sha256": None, "line": 0, "severity": 2}, report["php_error_origin"])
        self.assertEqual({"bytes": len(stderr), "sha256": hashlib.sha256(stderr).hexdigest()}, report["stderr"])
        self.assertEqual(hashlib.sha256(b"private-observed-stdout").hexdigest(), report["stdout"]["sha256"])
        self.assertNotIn("private-observed-stdout", message)

    def test_closed_exception_origin_is_retained_without_path_or_message(self):
        private_path = "/private-observed-path/file.php"
        origin = {"filename_sha256": hashlib.sha256(private_path.encode()).hexdigest(), "line": 193, "severity": 2}
        stderr = json.dumps({"mode": "clear-before", "error_class": "ErrorException", "origin": origin}).encode()
        message = self.refused_probe(stderr)
        report = json.loads(message.split(": ", 1)[1])
        self.assertEqual("ErrorException", report["php_error_class"])
        self.assertEqual(origin, report["php_error_origin"])
        self.assertNotIn(private_path, message)

    def test_invalid_extra_raw_or_unbounded_origin_is_discarded(self):
        valid = {"filename_sha256": "1" * 64, "line": 193, "severity": 2}
        variants = [None, [], {**valid, "path": "/private-observed-path"}]
        for key, invalid in [("filename_sha256", "/private-observed-path"), ("filename_sha256", "f" * 63),
                             ("line", True), ("line", -1), ("line", 1000001),
                             ("severity", True), ("severity", 3), ("severity", "private-observed-message")]:
            variants.append({**valid, key: invalid})
        for origin in variants:
            with self.subTest(origin=origin):
                stderr = json.dumps({"mode": "clear-before", "error_class": "ErrorException", "origin": origin}).encode()
                message = self.refused_probe(stderr)
                report = json.loads(message.split(": ", 1)[1])
                self.assertEqual("unavailable", report["php_error_class"])
                self.assertIsNone(report["php_error_origin"])
                self.assertNotIn("private-observed", message)

    def test_warning_severity_is_not_accepted_for_another_exception_class(self):
        origin = {"filename_sha256": None, "line": None, "severity": 2}
        stderr = json.dumps({"mode": "clear-before", "error_class": "RuntimeException", "origin": origin}).encode()
        report = json.loads(self.refused_probe(stderr).split(": ", 1)[1])
        self.assertEqual("unavailable", report["php_error_class"])
        self.assertIsNone(report["php_error_origin"])

    def test_foreign_malformed_oversized_or_unrecognized_stderr_never_discloses_payload(self):
        cases = [b'private-observed-stderr', b'\xff', b'{"mode":"clear-before","mode":"clear-before","error_class":"Error"}',
                 b'{"mode":"cache-build","error_class":"Error"}',
                 b'{"mode":"clear-before","error_class":"Error","message":"private-observed-stderr"}',
                 b'{"mode":"clear-before","error_class":"private-observed-stderr"}',
                 b'{"mode":"clear-before","error_class":[]}', b'private-observed-stderr' * 100]
        for stderr in cases:
            with self.subTest(bytes=len(stderr)):
                message = self.refused_probe(stderr)
                report = json.loads(message.split(": ", 1)[1])
                self.assertIn(report["php_error_class"], {"unavailable", "unrecognized"})
                self.assertNotIn("private-observed-stderr", message)
                self.assertNotIn("private-observed-stdout", message)
                self.assertLess(len(message), 700)

    def test_stderr_still_refuses_even_with_zero_exit_and_empty_stderr_keeps_exit(self):
        for code, stderr in [(0, b'{"mode":"clear-before","error_class":"Error"}'), (-9, b""), (1, b"")]:
            with self.subTest(code=code):
                report = json.loads(self.refused_probe(stderr, code).split(": ", 1)[1])
                self.assertEqual(code, report["returncode"])

    def test_cache_refusal_retains_ordinal_and_stops_before_later_effects(self):
        role = InertRole("application", self.phase_reports())
        original = role.command
        def command(*args, **kwargs):
            result = original(*args, **kwargs)
            if role.commands[-1]["mode"] == "cache-build":
                stderr = b'{"mode":"cache-build","error_class":"RuntimeException","origin":{"filename_sha256":null,"line":null,"severity":null}}'
                return subprocess.CompletedProcess([], 1, b"", stderr)
            return result
        role.command = command
        self.exercised = []
        metadata = self.verified()
        with self.assertRaisesRegex(observation.ObservationError, r"Cache probe 3/6 \(cache-build\):"):
            observation.cache_phases(None, role, self.program, metadata, self.source_classes, self.exercise)
        self.assertEqual(["clear-before", "inventory", "cache-build"], [call["mode"] for call in role.commands])
        self.assertEqual(["before"], [phase for phase, _role in self.exercised])

    def test_sdk_provenance_comes_from_the_actual_captured_installed_metadata(self):
        report = self.verified().report
        observed = observation.installed_sdk(report)
        self.assertEqual("3.35.0", observed["sdk"])
        self.assertEqual("7d38212910f72f27b9d8a1b48e304f2ce503d794", observed["sdk_source"])
        report["installed_base64"] = base64.b64encode(b'{"unselected":true}').decode()
        with self.assertRaises(observation.ObservationError):
            observation.installed_sdk(report)

    def test_program_or_source_lock_swap_refuses_before_transport(self):
        for program, lock in ((self.program[:-1], self.lock), (self.program, self.lock + b"\n")):
            role = InertRole("metadata", [self.metadata_report()])
            with self.assertRaises(observation.ObservationError):
                observation.verify_metadata(None, role, program, lock)
            self.assertEqual([], role.commands)

    def test_wrong_interpreter_launch_refuses_before_transport(self):
        role = InertRole("metadata", [self.metadata_report()])
        role.launch["Cmd"] = ["/dev/stdin", "metadata"]
        with self.assertRaises(observation.ObservationError):
            observation.verify_metadata(None, role, self.program, self.lock)
        self.assertEqual([], role.commands)

    def test_missing_extra_duplicate_dev_or_authority_changed_package_refuses(self):
        variants = []
        for mutation in ("missing", "duplicate", "extra", "dev", "authority"):
            installed = copy.deepcopy(self.installed)
            if mutation == "missing":
                installed["packages"].pop()
            elif mutation == "duplicate":
                installed["packages"].append(copy.deepcopy(installed["packages"][0]))
            elif mutation == "extra":
                item = copy.deepcopy(installed["packages"][0])
                item["name"] = "synthetic/extra"
                installed["packages"].append(item)
            elif mutation == "dev":
                installed["dev"] = True
            else:
                installed["packages"][0]["dist"]["reference"] = "a" * 40
            variants.append((mutation, installed))
        for mutation, installed in variants:
            with self.subTest(mutation=mutation):
                role = InertRole("metadata", [self.metadata_report(installed)])
                with self.assertRaises(identity.IdentityError):
                    observation.verify_metadata(None, role, self.program, self.lock)
                self.assertEqual(["metadata"], [call["mode"] for call in role.commands])

    def test_stale_cache_or_changed_php_configuration_refuses(self):
        reports = [self.metadata_report(), self.metadata_report(), self.metadata_report()]
        reports[0]["cache"] = self.cache(True)
        reports[1]["ini_loaded_file"] = "/unselected/php.ini"
        reports[2]["ini_before"]["auto_prepend_file"] = "/unselected/input.php"
        reports[2]["ini_after"] = copy.deepcopy(reports[2]["ini_before"])
        for report in reports:
            with self.subTest(report=report["ini_loaded_file"]):
                role = InertRole("metadata", [report])
                with self.assertRaises(observation.ObservationError):
                    observation.verify_metadata(None, role, self.program, self.lock)

    def test_malformed_raw_metadata_and_duplicate_keys_refuse(self):
        reports = [self.metadata_report(), self.metadata_report(), b'{"schema":1,"schema":2}']
        reports[0]["installed_base64"] += "!"
        reports[1]["installed_sha256"] = "a" * 64
        for report in reports:
            with self.subTest(raw=isinstance(report, bytes)):
                role = InertRole("metadata", [report])
                with self.assertRaises((observation.ObservationError, identity.IdentityError)):
                    observation.verify_metadata(None, role, self.program, self.lock)

    def test_exact_phase_order_uses_one_role_and_the_verified_byte_seal(self):
        role, result = self.phases()
        self.assertEqual(["clear-before", "inventory", "cache-build", "inventory", "clear-after", "inventory"],
                         [call["mode"] for call in role.commands])
        self.assertTrue(all(call["data"] == self.program and call["arguments"][-1] == self.installed_sha for call in role.commands))
        self.assertEqual([("before", role.identifier), ("cached", role.identifier), ("cleared", role.identifier)], self.exercised)
        self.assertEqual({"outcome": "matched", "route_count": 1}, result["route_comparison"])

    def test_autoload_include_paths_match_only_the_sealed_lock_declarations(self):
        declared = tuple("/app/vendor/" + package["name"]
                         for package in json.loads(self.lock)["packages"] if package.get("include-path"))
        self.assertEqual(observation.COMPOSER_INCLUDE_PATHS, declared)
        self.assertEqual([["./"], ["."]], [package["include-path"]
                         for package in json.loads(self.lock)["packages"] if package.get("include-path")])
        self.phases()
        self.assertEqual(["before", "cached", "cleared"], [phase for phase, _identifier in self.exercised])

    def test_missing_foreign_reordered_or_duplicate_autoload_paths_refuse_before_http(self):
        paths = observation.COMPOSER_INCLUDE_PATHS
        variants = [observation.INITIAL_INCLUDE_PATH,
                    ":".join((*reversed(paths), observation.INITIAL_INCLUDE_PATH)),
                    ":".join((*paths, paths[0], observation.INITIAL_INCLUDE_PATH)),
                    ":".join((*paths, "/unselected/private-input", observation.INITIAL_INCLUDE_PATH)),
                    ":".join((*paths, "/unselected/tail")),
                    ":".join((paths[0] + "/../foreign", paths[1], observation.INITIAL_INCLUDE_PATH))]
        for value in variants:
            reports = self.phase_reports()
            reports[0]["ini_after"]["include_path"] = value
            with self.subTest(value=value), self.assertRaises(observation.ObservationError):
                self.phases(reports)
            self.assertEqual([], self.exercised)

    def test_other_ini_changes_and_metadata_autoload_remain_refusals(self):
        for key in sorted(observation.INI_KEYS - {"include_path"}):
            reports = self.phase_reports()
            reports[0]["ini_after"][key] = "unselected-private-value"
            with self.subTest(key=key), self.assertRaises(observation.ObservationError) as error:
                self.phases(reports)
            self.assertIn(key, str(error.exception))
            self.assertNotIn("unselected-private-value", str(error.exception))
            self.assertEqual([], self.exercised)
        report = self.metadata_report()
        report["ini_after"]["include_path"] = ":".join(
            (*observation.COMPOSER_INCLUDE_PATHS, observation.INITIAL_INCLUDE_PATH))
        role = InertRole("metadata", [report])
        with self.assertRaises(observation.ObservationError):
            observation.verify_metadata(None, role, self.program, self.lock)

    def test_cross_image_or_run_and_missing_source_authority_refuse_before_command(self):
        metadata = self.verified()
        for changed in (replace(metadata, image="sha256:" + "9" * 64), replace(metadata, run="another")):
            role = InertRole("application", self.phase_reports())
            with self.assertRaises(observation.ObservationError):
                observation.cache_phases(None, role, self.program, changed, self.source_classes, self.exercise)
            self.assertEqual([], role.commands)
        role = InertRole("application", self.phase_reports())
        with self.assertRaises(observation.ObservationError):
            observation.cache_phases(None, role, self.program, metadata, {}, self.exercise)
        self.assertEqual([], role.commands)

    def test_changed_cached_routes_refuse_before_cached_http_effect(self):
        reports = self.phase_reports()
        reports[3]["routes"][0]["uri"] = "changed-route"
        with self.assertRaises(identity.IdentityError):
            self.phases(reports)
        self.assertEqual(["before"], [phase for phase, _identifier in self.exercised])

    def test_stale_cache_or_code_refuses_before_cached_http_effect(self):
        for change in ("cache", "classes", "configuration"):
            reports = self.phase_reports()
            if change == "cache":
                reports[3]["cache"]["sha256"] = "7" * 64
            elif change == "classes":
                reports[3]["classes"]["Illuminate\\Foundation\\Application"]["sha256"] = "8" * 64
            else:
                reports[3]["ini_before"]["include_path"] = "changed"
                reports[3]["ini_after"]["include_path"] = "changed"
            with self.subTest(change=change), self.assertRaises(observation.ObservationError):
                self.phases(reports)
            self.assertEqual(["before"], [phase for phase, _identifier in self.exercised])

    def test_boolean_command_exit_and_missing_clear_after_refuse(self):
        reports = self.phase_reports()
        reports[0]["exit_status"] = False
        with self.assertRaises(observation.ObservationError):
            self.phases(reports)
        reports = self.phase_reports()
        reports[4]["cache"] = self.cache(True)
        with self.assertRaises(observation.ObservationError):
            self.phases(reports)
        self.assertEqual(["before", "cached"], [phase for phase, _identifier in self.exercised])

    def test_failed_http_callback_stops_before_next_cache_effect(self):
        role = InertRole("application", self.phase_reports())
        def refuse(_phase, _role):
            raise RuntimeError("synthetic HTTP refusal")
        metadata = self.verified()
        with self.assertRaisesRegex(RuntimeError, "synthetic HTTP refusal"):
            observation.cache_phases(None, role, self.program, metadata, self.source_classes, refuse)
        self.assertEqual(["clear-before", "inventory"], [call["mode"] for call in role.commands])


if __name__ == "__main__":
    unittest.main()
