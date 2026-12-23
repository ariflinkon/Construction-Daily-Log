import 'dart:convert';

import 'package:sqlite3/sqlite3.dart' show Row;

import 'client.dart';
import 'util.dart';

/// One thing a person did that the server does not know yet.
///
/// | kind | target | body |
/// |---|---|---|
/// | create | | the log |
/// | upload | the recording or photo on this device | |
/// | process, write, delete | | |
/// | patch | | fields of the log |
/// | note | | text to add to the written note |
/// | submit, approve, reopen, return | | the note for "return" |
/// | item_add | the new row | section, data |
/// | item_edit | the row | data, needs_check |
/// | item_delete | the row | |
/// | item_order | | section, ids |
/// | photo_edit, voice_edit | the photo or voice note | fields |
/// | photo_delete, voice_delete | the photo or voice note | |
/// | media_order | | kind, ids |
class Change {
  const Change({
    required this.id,
    required this.log,
    required this.kind,
    required this.at,
    this.target,
    this.body = const {},
    this.base = const {},
    this.version,
    this.error,
  });

  Change.fromRow(Row row)
    : id = row['id'] as String,
      log = row['log'] as String,
      kind = row['kind'] as String,
      target = row['target'] as String?,
      body = jsonDecode(row['body'] as String) as Json,
      base = jsonDecode(row['base'] as String) as Json,
      version = row['version'] as int?,
      error = row['error'] == null ? null : ApiError.fromJson(jsonDecode(row['error'] as String) as Json),
      at = row['at'] as String;

  /// Also the name of the new record and the key that keeps the server from making it twice.
  final String id;
  final String log;
  final String kind;
  final String? target;
  final Json body;

  /// What the fields said before, to find out later whether somebody else changed the same ones.
  final Json base;

  /// The version of the record that the person saw.
  final int? version;
  final ApiError? error;
  final String at;

  bool get isDecision => const {'submit', 'approve', 'reopen', 'return'}.contains(kind);

  /// The status a decision leads to.
  String get leadsTo => switch (kind) {
    'submit' => 'pending_approval',
    'approve' => 'approved',
    _ => 'review',
  };
}

/// A log in a list.
extension type const Line(Json json) implements LogLine {
  int get waiting => json['waiting'] as int? ?? 0;

  /// Something about it needs the person before it can be sent.
  bool get stopped => json['stopped'] as bool? ?? false;
}

const sections = ['work_done', 'manpower', 'equipment', 'materials', 'issues', 'safety', 'visitors', 'next_day'];

/// The server's copy with the changes of this device on top. Null when there is nothing (any more).
Json? shown(Json? server, List<Change> changes, Me? me) {
  Json? log = server == null ? null : copyOf(server);
  for (final change in changes) {
    if (change.kind == 'delete') {
      return null;
    }
    if (change.kind == 'create') {
      // The server may have it already, when only the answer was lost.
      log ??= _new(change, me);
    } else if (log != null) {
      _apply(log, change, me);
    }
  }
  return log;
}

Json _new(Change change, Me? me) {
  final body = change.body;
  final noWork = body['log_type'] == 'no_work';
  return {
    'id': change.log,
    'project': change.base['project'],
    'number': 0,
    'date': body['date'],
    'shift': body['shift'] ?? 'full_day',
    'log_type': body['log_type'] ?? 'normal',
    'no_work_reason': body['no_work_reason'],
    'status': noWork || body['manual'] == true ? 'review' : 'draft',
    'revision': 1,
    'language': body['language'] ?? 'bn',
    for (final empty in [
      'summary_bn',
      'summary_en',
      'problem',
      'approved_at',
      'weather',
      'weather_note',
      'return_note',
      'carried_from',
      'submitted_by',
      'submitted_at',
      'approved_by',
      'progress',
    ])
      empty: null,
    'hours_lost': body['hours_lost'],
    'capture_notes': body['capture_notes'],
    'lock_version': 1,
    'author': me == null ? null : {'id': me.user.id, 'name': me.user.name},
    'updated_at': change.at,
    'process_count': 0,
    'open_questions': <Object?>[],
    'items': {for (final section in sections) section: <Object?>[]},
    'photos': <Object?>[],
    'voice_notes': <Object?>[],
  };
}

void _apply(Json log, Change change, Me? me) {
  final body = change.body;
  final person = me == null ? null : {'id': me.user.id, 'name': me.user.name};
  Json? find(String list) => (log[list] as List).cast<Json>().where((one) => one['id'] == change.target).firstOrNull;
  switch (change.kind) {
    case 'patch':
      log.addAll(copyOf(body));
      if (body['log_type'] == 'normal') {
        log['no_work_reason'] = null;
      }
    case 'note':
      log['capture_notes'] = [?log['capture_notes'], body['text']].join('\n');
    case 'write':
      log['status'] = 'review';
      // As the server does: the typed note is the summary until there is a better one.
      final note = (log['capture_notes'] as String? ?? '').trim();
      if (log['summary_bn'] == null && log['summary_en'] == null && note.isNotEmpty && note.length <= 3000) {
        log['summary_${log['language']}'] = note;
      }
    case 'submit' || 'approve' || 'reopen' || 'return':
      log['status'] = change.leadsTo;
      switch (change.kind) {
        case 'submit':
          log.addAll({'submitted_by': person, 'submitted_at': change.at, 'return_note': null});
        case 'approve':
          log.addAll({'approved_by': person, 'approved_at': change.at, 'return_note': null});
        case 'return':
          log['return_note'] = body['note'];
        case 'reopen':
          log.addAll({
            'revision': (log['revision'] as int) + 1,
            'approved_by': null,
            'approved_at': null,
            'submitted_by': null,
            'submitted_at': null,
          });
      }
    case 'item_add':
      final rows = _rows(log, body['section'] as String);
      if (rows.every((row) => row['id'] != change.target)) {
        rows.add({
          'id': change.target,
          'section': body['section'],
          'position': rows.length + 1,
          'data': copyOf(body['data'] as Json),
          'source': {'type': 'user', 'id': null, 'start_ms': null, 'end_ms': null},
          'spoken': null,
          'confidence': null,
          'needs_check': false,
          'lock_version': 1,
        });
      }
    case 'item_edit' || 'item_delete':
      for (final section in sections) {
        final rows = _rows(log, section);
        if (change.kind == 'item_delete') {
          rows.removeWhere((row) => row['id'] == change.target);
          continue;
        }
        for (final row in rows.where((row) => row['id'] == change.target)) {
          (row['data'] as Json).addAll(copyOf(body['data'] as Json? ?? {}));
          row['needs_check'] = body['needs_check'] ?? (body['data'] == null ? row['needs_check'] : false);
        }
      }
    case 'item_order':
      _sort(_rows(log, body['section'] as String), body['ids'] as List);
    case 'media_order':
      _sort((log[body['kind']] as List).cast<Json>(), body['ids'] as List);
    case 'photo_edit':
      final photo = find('photos')?..addAll(copyOf(body));
      if (photo != null && ['caption_bn', 'caption_en', 'category'].any(body.containsKey)) {
        photo['needs_check'] = false;
      }
    case 'voice_edit':
      find('voice_notes')?.addAll({...body, 'transcript_edited': true});
    case 'photo_delete':
      (log['photos'] as List).removeWhere((one) => (one as Json)['id'] == change.target);
    case 'voice_delete':
      (log['voice_notes'] as List).removeWhere((one) => (one as Json)['id'] == change.target);
  }
}

List<Json> _rows(Json log, String section) => ((log['items'] as Json)[section] as List).cast<Json>();

void _sort(List<Json> list, List<dynamic> ids) {
  int place(Json one) => ids.contains(one['id']) ? ids.indexOf(one['id']) : ids.length;
  final sorted = [...list]..sort((a, b) => place(a).compareTo(place(b)));
  list.setAll(0, sorted);
}

/// Fields that both this person and somebody else changed, and not to the same value.
List<String> clashes(Json base, Json mine, Json theirs) => [
  for (final field in mine.keys)
    if (!same(theirs[field], mine[field]) && !same(theirs[field], base[field])) field,
];

/// What a person sees when they decide about a log. Versions and times are left out.
Json contentOf(Json log) => {
  for (final field in [
    'date',
    'shift',
    'log_type',
    'no_work_reason',
    'summary_bn',
    'summary_en',
    'weather',
    'weather_note',
    'hours_lost',
    'capture_notes',
  ])
    field: log[field],
  'items': {
    for (final section in sections) section: {for (final row in _rows(log, section)) row['id'] as String: row['data']},
  },
  'photos': {
    for (final photo in (log['photos'] as List).cast<Json>())
      photo['id'] as String: [photo['caption_bn'], photo['caption_en'], photo['include_in_report']],
  },
};
