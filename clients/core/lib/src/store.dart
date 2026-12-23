import 'dart:convert';
import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:path/path.dart' as p;
import 'package:sqlite3/sqlite3.dart';

import 'client.dart';
import 'overlay.dart';
import 'util.dart';

/// Something captured on this device: a recording or a photo.
class Media {
  Media(Row row)
    : id = row['id'] as String,
      log = row['log'] as String,
      kind = row['kind'] as String,
      path = row['path'] as String,
      position = row['position'] as int,
      at = row['at'] as String,
      ms = row['ms'] as int,
      bytes = row['bytes'] as int,
      upload = row['upload'] as String?,
      ready = row['ready'] == 1;

  final String id;

  /// The capture or the log it belongs to.
  final String log;

  /// voice or photo
  final String kind;

  /// Inside the folder of the owner. iOS gives the app another folder after each update.
  final String path;
  final int position;
  final String at;
  final int ms;
  final int bytes;
  final String? upload;

  /// False while it is still being recorded.
  final bool ready;
}

/// A new record that the server does not have yet: an expense or the attendance of a day, written without a network.
class Paper {
  Paper(Row row)
    : id = row['id'] as String,
      title = row['title'] as String,
      body = jsonDecode(row['body'] as String) as Json,
      files = (jsonDecode(row['files'] as String) as List).cast(),
      record = row['record'] as String?,
      error = row['error'] == null ? null : ApiError.fromJson(jsonDecode(row['error'] as String) as Json),
      at = row['at'] as String;

  final String id;
  final String title;

  /// What POST /records gets.
  final Json body;

  /// Each with its key, its name and its path inside the folder of the owner.
  final List<Json> files;

  /// The server has the record itself, and only files are missing.
  final String? record;
  final ApiError? error;
  final String at;
}

/// The copy on this device, of one person in one company: what the server said, what is not sent yet, and what is
/// being captured. The background worker opens the same file, so nothing is kept only in memory.
class Store extends ChangeNotifier {
  Store._(this.folder, this._db) {
    _db.execute('''
      PRAGMA journal_mode = WAL;
      PRAGMA synchronous = FULL;
      PRAGMA busy_timeout = 8000;
      PRAGMA foreign_keys = ON;
    ''');
    _upgrade();
  }

  factory Store.open(Directory folder) {
    folder.createSync(recursive: true);
    for (final name in ['media', 'kept']) {
      Directory(p.join(folder.path, name)).createSync();
    }
    return Store._(folder, sqlite3.open(p.join(folder.path, 'sitelog.db')));
  }

  final Directory folder;
  final Database _db;

  /// Goes up when a record changed on the server through this device, so open lists ask again.
  final ValueNotifier<int> round = ValueNotifier(0);

  /// Each step is applied once and never changed afterwards.
  static const _steps = [
    '''
      CREATE TABLE facts (name TEXT PRIMARY KEY, value TEXT NOT NULL);
      CREATE TABLE leases (name TEXT PRIMARY KEY, holder TEXT NOT NULL, until INTEGER NOT NULL);
      CREATE TABLE projects (id TEXT PRIMARY KEY, json TEXT NOT NULL);
      CREATE TABLE logs (id TEXT PRIMARY KEY, day TEXT NOT NULL, project TEXT NOT NULL, status TEXT NOT NULL, line TEXT NOT NULL, server TEXT);
      CREATE INDEX logs_day ON logs (day DESC, project);
      CREATE TABLE reports (id TEXT PRIMARY KEY, log TEXT, project TEXT NOT NULL, json TEXT NOT NULL);
      CREATE INDEX reports_log ON reports (log);
      CREATE TABLE captures (id TEXT PRIMARY KEY, json TEXT NOT NULL, at INTEGER NOT NULL);
      CREATE TABLE media (id TEXT PRIMARY KEY, log TEXT NOT NULL, kind TEXT NOT NULL, path TEXT NOT NULL, position INTEGER NOT NULL,
        at TEXT NOT NULL, ms INTEGER NOT NULL DEFAULT 0, bytes INTEGER NOT NULL DEFAULT 0, upload TEXT, ready INTEGER NOT NULL DEFAULT 1);
      CREATE INDEX media_log ON media (log, position);
      CREATE TABLE changes (seq INTEGER PRIMARY KEY AUTOINCREMENT, id TEXT NOT NULL UNIQUE, log TEXT NOT NULL, kind TEXT NOT NULL, target TEXT,
        body TEXT NOT NULL, base TEXT NOT NULL, version INTEGER, error TEXT, at TEXT NOT NULL);
      CREATE INDEX changes_log ON changes (log, seq);
    ''',
    '''
      CREATE TABLE answers (name TEXT PRIMARY KEY, json TEXT NOT NULL, at TEXT NOT NULL);
      CREATE INDEX answers_at ON answers (at);
      CREATE TABLE papers (id TEXT PRIMARY KEY, title TEXT NOT NULL, body TEXT NOT NULL, files TEXT NOT NULL, record TEXT, error TEXT, at TEXT NOT NULL);
    ''',
  ];

  void _upgrade() => _write(() {
    final now = _db.select('PRAGMA user_version').first.values.first! as int;
    for (var step = now; step < _steps.length; step++) {
      _db.execute(_steps[step]);
    }
    _db.execute('PRAGMA user_version = ${_steps.length}');
  });

  bool _inside = false;

  T _write<T>(T Function() work) {
    if (_inside) {
      return work();
    }
    _db.execute('BEGIN IMMEDIATE');
    _inside = true;
    try {
      final result = work();
      _db.execute('COMMIT');
      return result;
    } on Object {
      _db.execute('ROLLBACK');
      rethrow;
    } finally {
      _inside = false;
    }
  }

  /// Several changes that belong together: all of them are kept, or none.
  T together<T>(T Function() work) {
    final result = _write(work);
    notifyListeners();
    return result;
  }

  int? _seen;

  /// The background worker may have written while the app was closed or asleep.
  void look() {
    final version = _db.select('PRAGMA data_version').first.values.first as int;
    if (_seen != null && _seen != version) {
      notifyListeners();
    }
    _seen = version;
  }

  File file(String path) => File(p.join(folder.path, path));

  void close() => _db.close();

  /// Signing out leaves nothing behind.
  void erase() {
    close();
    folder.deleteSync(recursive: true);
  }

  // ---- facts

  String? fact(String name) =>
      _db.select('SELECT value FROM facts WHERE name = ?', [name]).firstOrNull?['value'] as String?;

  void setFact(String name, String? value) => together(
    () => value == null
        ? _db.execute('DELETE FROM facts WHERE name = ?', [name])
        : _db.execute('INSERT INTO facts VALUES (?, ?) ON CONFLICT DO UPDATE SET value = excluded.value', [
            name,
            value,
          ]),
  );

  Json? jsonFact(String name) {
    final text = fact(name);
    return text == null ? null : jsonDecode(text) as Json;
  }

  Me? get me {
    final json = jsonFact('me');
    return json == null ? null : Me(json);
  }

  AppConfig? get config {
    final json = jsonFact('config');
    return json == null ? null : AppConfig(json);
  }

  // ---- one at a time, across the app and its background worker

  bool take(String name, String holder, Duration time) => _write(() {
    final now = DateTime.now().millisecondsSinceEpoch;
    _db.execute(
      'INSERT INTO leases VALUES (?, ?, ?) ON CONFLICT DO UPDATE SET holder = excluded.holder, until = excluded.until WHERE until < ? OR holder = excluded.holder',
      [name, holder, now + time.inMilliseconds, now],
    );
    return _db.select('SELECT holder FROM leases WHERE name = ?', [name]).first['holder'] == holder;
  });

  void give(String name, String holder) =>
      _db.execute('DELETE FROM leases WHERE name = ? AND holder = ?', [name, holder]);

  // ---- projects

  List<Project> projects({bool all = false}) {
    final list = [
      for (final row in _db.select('SELECT json FROM projects')) Project(jsonDecode(row['json'] as String) as Json),
    ];
    return list.where((one) => all || one.status == 'active').toList()..sort((a, b) => a.id.compareTo(b.id));
  }

  Project? project(String id) {
    final row = _db.select('SELECT json FROM projects WHERE id = ?', [id]).firstOrNull;
    return row == null ? null : Project(jsonDecode(row['json'] as String) as Json);
  }

  void putProject(Json json) => together(
    () => _db.execute('INSERT INTO projects VALUES (?, ?) ON CONFLICT DO UPDATE SET json = excluded.json', [
      json['id'],
      jsonEncode(json),
    ]),
  );

  // ---- logs

  Json? serverLog(String id) {
    final text = _db.select('SELECT server FROM logs WHERE id = ?', [id]).firstOrNull?['server'] as String?;
    return text == null ? null : jsonDecode(text) as Json;
  }

  /// The log as this person left it: the server's copy with everything that is not sent yet.
  Log? log(String id) {
    final json = shown(serverLog(id), changes(id), me);
    return json == null ? null : Log(json);
  }

  void putLog(Json json) => together(() {
    final id = json['id'] as String;
    _db.execute("INSERT INTO logs VALUES (?, ?, ?, '', '{}', ?) ON CONFLICT DO UPDATE SET server = excluded.server", [
      id,
      json['date'],
      (json['project'] as Json)['id'],
      jsonEncode(json),
    ]);
    _line(id);
  });

  /// Writes what lists show of a log, so a list does not have to read whole logs.
  void _line(String id) {
    final log = shown(serverLog(id), changes(id), me);
    if (log == null) {
      _db.execute('DELETE FROM logs WHERE id = ?', [id]);
      return;
    }
    final waiting = changes(id);
    final line = {
      ...log..removeWhere(
        (key, _) =>
            const {'items', 'photos', 'voice_notes', 'progress', 'open_questions', 'capture_notes'}.contains(key),
      ),
      'waiting': waiting.length,
      'stopped': waiting.any((change) => change.error != null),
    };
    _db.execute(
      'INSERT INTO logs (id, day, project, status, line) VALUES (?, ?, ?, ?, ?) ON CONFLICT DO UPDATE SET day = excluded.day, project = excluded.project, status = excluded.status, line = excluded.line',
      [id, log['date'], (log['project'] as Json)['id'], log['status'], jsonEncode(line)],
    );
  }

  List<Line> lines({
    String? project,
    Set<String>? statuses,
    String? day,
    String? from,
    String? to,
    int limit = 1000,
    int offset = 0,
  }) {
    final where = <String>[], values = <Object?>[];
    void add(String text, Object? value) {
      if (value != null) {
        where.add(text);
        values.add(value);
      }
    }

    add('project = ?', project);
    add('day = ?', day);
    add('day >= ?', from);
    add('day <= ?', to);
    if (statuses != null) {
      where.add('status IN (${List.filled(statuses.length, '?').join(',')})');
      values.addAll(statuses);
    }
    return [
      for (final row in _db.select(
        'SELECT line FROM logs ${where.isEmpty ? '' : 'WHERE ${where.join(' AND ')}'} ORDER BY day DESC, id DESC LIMIT ? OFFSET ?',
        [...values, limit, offset],
      ))
        Line(jsonDecode(row['line'] as String) as Json),
    ];
  }

  /// The last working day before this one, for the reminder of what was planned and who was there.
  Log? before(String project, String day) {
    final row = _db.select(
      "SELECT id FROM logs WHERE project = ? AND day < ? AND status IN ('review', 'pending_approval', 'approved') AND json_extract(line, '\$.log_type') = 'normal' ORDER BY day DESC, id DESC LIMIT 1",
      [project, day],
    ).firstOrNull;
    return row == null ? null : log(row['id'] as String);
  }

  // ---- reports

  List<Report> reports({String? log, String? project}) => [
    for (final row in _db.select(
      log != null
          ? 'SELECT json FROM reports WHERE log = ? ORDER BY id DESC'
          : 'SELECT json FROM reports WHERE project = ? AND log IS NULL ORDER BY id DESC',
      [log ?? project],
    ))
      Report(jsonDecode(row['json'] as String) as Json),
  ];

  void putReport(Json json) => together(
    () => _db.execute('INSERT INTO reports VALUES (?, ?, ?, ?) ON CONFLICT DO UPDATE SET json = excluded.json', [
      json['id'],
      json['log_id'],
      json['project_id'],
      jsonEncode(json),
    ]),
  );

  // ---- what the server sent

  void apply(Changes news) => together(() {
    for (final one in news.changes) {
      final id = one['id'] as String;
      final data = one['data'] as Json?;
      switch ((one['entity'], one['change'])) {
        case ('reset', _):
          _forget();
        case ('project', 'upsert'):
          putProject(data!);
        case ('log', 'upsert'):
          putLog(data!);
        case ('report', 'upsert'):
          putReport(data!);
        case ('project', _):
          _db.execute('DELETE FROM projects WHERE id = ?', [id]);
        case ('report', _):
          _db.execute('DELETE FROM reports WHERE id = ?', [id]);
        case ('log', _):
          // With changes that are not sent, the person is told first. Sending them finds out.
          if (changes(id).isEmpty) {
            removeLog(id);
          }
      }
    }
    setFact('cursor', news.cursor);
  });

  void removeLog(String id) => together(() {
    _db.execute('UPDATE logs SET server = NULL WHERE id = ?', [id]);
    _line(id);
  });

  /// A full copy comes next. What was made here stays.
  void _forget() {
    for (final table in ['projects', 'reports', 'logs WHERE id NOT IN (SELECT log FROM changes)']) {
      _db.execute('DELETE FROM $table');
    }
  }

  void startAgain() => together(() {
    _forget();
    setFact('cursor', null);
  });

  // ---- what is not sent yet

  List<Change> changes([String? log]) => [
    for (final row
        in log == null
            ? _db.select('SELECT * FROM changes ORDER BY seq')
            : _db.select('SELECT * FROM changes WHERE log = ? ORDER BY seq', [log]))
      Change.fromRow(row),
  ];

  /// Remembers something the person did. It is shown at once and sent when there is a network.
  Change add(
    String log,
    String kind, {
    String? id,
    String? target,
    Json body = const {},
    Json base = const {},
    int? version,
  }) => together(() {
    final change = Change(
      id: id ?? newId(),
      log: log,
      kind: kind,
      target: target,
      body: body,
      base: base,
      version: version,
      at: DateTime.now().toUtc().toIso8601String(),
    );
    _db.execute(
      'INSERT INTO changes (id, log, kind, target, body, base, version, at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
      [change.id, log, kind, target, jsonEncode(body), jsonEncode(base), version, change.at],
    );
    _line(log);
    return change;
  });

  bool has(Change change) => _db.select('SELECT 1 FROM changes WHERE id = ?', [change.id]).isNotEmpty;

  /// The server has it, or the person gave it up.
  void drop(Change change) => together(() {
    _db.execute('DELETE FROM changes WHERE id = ?', [change.id]);
    _line(change.log);
  });

  void revise(Change change, {int? version, Json? body, Json? base}) => together(() {
    _db.execute(
      'UPDATE changes SET version = coalesce(?, version), body = coalesce(?, body), base = coalesce(?, base), error = NULL WHERE id = ?',
      [version, body == null ? null : jsonEncode(body), base == null ? null : jsonEncode(base), change.id],
    );
    _line(change.log);
  });

  /// Why the server refused. Nothing more of this log is sent until the person decides.
  void stop(Change change, ApiError? error) => together(() {
    _db.execute('UPDATE changes SET error = ? WHERE id = ?', [
      error == null ? null : jsonEncode(error.toJson()),
      change.id,
    ]);
    _line(change.log);
  });

  /// A change here moved the record from one version to the next, so what waits behind it was made on top of that.
  void follow(String log, {String? target, required int from, required int to}) => _write(
    () => _db.execute(
      'UPDATE changes SET version = ? WHERE log = ? AND version = ? AND error IS NULL AND ${target == null ? 'target IS NULL' : 'target = ?'}',
      [to, log, from, ?target],
    ),
  );

  /// There is a log for that day already. Everything that was captured goes into it.
  void moveTo(String from, String to) => together(() {
    final create = changes(from).firstWhere((change) => change.kind == 'create');
    _db.execute('DELETE FROM changes WHERE id = ?', [create.id]);
    _db.execute('UPDATE changes SET log = ?, version = NULL WHERE log = ?', [to, from]);
    _db.execute('UPDATE media SET log = ?, position = position + 1000 WHERE log = ?', [to, from]);
    _db.execute('DELETE FROM logs WHERE id = ?', [from]);
    if (create.body['capture_notes'] case final String note) {
      add(to, 'note', body: {'text': note});
    }
    _line(to);
  });

  /// Takes back everything of a log that was not sent.
  void giveUp(String log) {
    final gone = changes(log).any((change) => change.error?.code == 'NOT_FOUND');
    final files = [for (final one in media(log)) file(one.path)];
    together(() {
      _db.execute('DELETE FROM changes WHERE log = ?', [log]);
      _db.execute('DELETE FROM media WHERE log = ?', [log]);
      gone ? removeLog(log) : _line(log);
    });
    files.forEach(_remove);
  }

  // ---- what the server said last, and new records

  static const _answers = 400;

  (String, String)? answer(String name) {
    final row = _db.select('SELECT json, at FROM answers WHERE name = ?', [name]).firstOrNull;
    return row == null ? null : (row['json'] as String, row['at'] as String);
  }

  /// Nobody waits for this, so nobody is told.
  void putAnswer(String name, String json) => _write(() {
    _db.execute(
      'INSERT INTO answers VALUES (?, ?, ?) ON CONFLICT DO UPDATE SET json = excluded.json, at = excluded.at',
      [name, json, DateTime.now().toUtc().toIso8601String()],
    );
    _db.execute('DELETE FROM answers WHERE at < (SELECT at FROM answers ORDER BY at DESC LIMIT 1 OFFSET $_answers)');
  });

  List<Paper> papers() => [for (final row in _db.select('SELECT * FROM papers ORDER BY at')) Paper(row)];

  Paper? paper(String id) {
    final row = _db.select('SELECT * FROM papers WHERE id = ?', [id]).firstOrNull;
    return row == null ? null : Paper(row);
  }

  void keepPaper(String id, Json body, {required String title, List<Attachment> files = const []}) {
    final kept = <Json>[];
    for (final one in files) {
      final key = newId(), path = 'media/$key';
      file(path).writeAsBytesSync(one.bytes, flush: true);
      kept.add({'key': key, 'name': one.name, 'path': path});
    }
    dropPaper(id);
    together(
      () => _db.execute('INSERT INTO papers (id, title, body, files, at) VALUES (?, ?, ?, ?, ?)', [
        id,
        title,
        jsonEncode(body),
        jsonEncode(kept),
        DateTime.now().toUtc().toIso8601String(),
      ]),
    );
  }

  void paperArrived(String id, String record) =>
      together(() => _db.execute('UPDATE papers SET record = ?, error = NULL WHERE id = ?', [record, id]));

  void paperFileArrived(Paper paper, Json sent) {
    together(
      () => _db.execute('UPDATE papers SET files = ? WHERE id = ?', [
        jsonEncode([
          for (final one in paper.files)
            if (one['key'] != sent['key']) one,
        ]),
        paper.id,
      ]),
    );
    _remove(file(sent['path'] as String));
  }

  void stopPaper(String id, ApiError? error) => together(
    () => _db.execute('UPDATE papers SET error = ? WHERE id = ?', [
      error == null ? null : jsonEncode(error.toJson()),
      id,
    ]),
  );

  void dropPaper(String id) {
    final old = paper(id);
    if (old != null) {
      together(() => _db.execute('DELETE FROM papers WHERE id = ?', [id]));
      for (final one in old.files) {
        _remove(file(one['path'] as String));
      }
    }
  }

  // ---- capturing

  List<Json> captures() => [
    for (final row in _db.select('SELECT json FROM captures ORDER BY at DESC'))
      jsonDecode(row['json'] as String) as Json,
  ];

  void putCapture(Json json) => together(
    () => _db.execute(
      'INSERT INTO captures VALUES (?, ?, ?) ON CONFLICT DO UPDATE SET json = excluded.json, at = excluded.at',
      [json['id'], jsonEncode(json), DateTime.now().millisecondsSinceEpoch],
    ),
  );

  void removeCapture(String id) => together(() => _db.execute('DELETE FROM captures WHERE id = ?', [id]));

  List<Media> media(String log, {String? kind}) => [
    for (final row in _db.select('SELECT * FROM media WHERE log = ? ORDER BY kind DESC, position, id', [log]))
      if (kind == null || row['kind'] == kind) Media(row),
  ];

  Media? medium(String id) {
    final row = _db.select('SELECT * FROM media WHERE id = ?', [id]).firstOrNull;
    return row == null ? null : Media(row);
  }

  /// Recordings that were running when the app died.
  List<Media> unfinished() => [for (final row in _db.select('SELECT * FROM media WHERE ready = 0')) Media(row)];

  void addMedia({
    required String id,
    required String log,
    required String kind,
    required String path,
    required DateTime at,
    int ms = 0,
    int bytes = 0,
    bool ready = true,
  }) => together(
    () => _db.execute(
      'INSERT INTO media (id, log, kind, path, position, at, ms, bytes, ready) SELECT ?, ?, ?, ?, coalesce(max(position), 0) + 1, ?, ?, ?, ? FROM media WHERE log = ? AND kind = ?',
      [id, log, kind, path, at.toUtc().toIso8601String(), ms, bytes, ready ? 1 : 0, log, kind],
    ),
  );

  void finishMedia(String id, {required int ms, required int bytes}) =>
      together(() => _db.execute('UPDATE media SET ms = ?, bytes = ?, ready = 1 WHERE id = ?', [ms, bytes, id]));

  void orderMedia(List<String> ids) => together(() {
    for (final (place, id) in ids.indexed) {
      _db.execute('UPDATE media SET position = ? WHERE id = ?', [place + 1, id]);
    }
  });

  /// More recordings and photos for a log that has some. They go to the end.
  void joinMedia(String capture, String log) =>
      _write(() => _db.execute('UPDATE media SET log = ?, position = position + 1000 WHERE log = ?', [log, capture]));

  void setUpload(String id, String? upload) =>
      _write(() => _db.execute('UPDATE media SET upload = ? WHERE id = ?', [upload, id]));

  void removeMedia(String id) {
    final media = medium(id);
    if (media != null) {
      together(() {
        _db.execute('DELETE FROM media WHERE id = ?', [id]);
        _db.execute("DELETE FROM changes WHERE kind = 'upload' AND target = ?", [id]);
        if (changes(media.log).isNotEmpty) {
          _line(media.log);
        }
      });
      _remove(file(media.path));
    }
  }

  static void _remove(File file) {
    if (file.existsSync()) {
      file.deleteSync();
    }
  }

  /// How much on this device is not on the server yet.
  ({int logs, int voices, int photos, int open, int papers}) get unsent {
    int count(String sql) => _db.select(sql).first.values.first! as int;
    return (
      logs: count('SELECT count(DISTINCT log) FROM changes'),
      voices: count("SELECT count(*) FROM media WHERE kind = 'voice'"),
      photos: count("SELECT count(*) FROM media WHERE kind = 'photo'"),
      open: count('SELECT count(*) FROM captures'),
      papers: count('SELECT count(*) FROM papers'),
    );
  }
}
