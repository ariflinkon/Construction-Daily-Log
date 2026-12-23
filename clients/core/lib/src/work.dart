import 'dart:convert';

import 'client.dart';
import 'engine.dart';
import 'overlay.dart';
import 'store.dart';
import 'util.dart';

/// What a person can do with a log. Everything is kept on the device first, so it works without a network.
class Work {
  const Work(this.store, this.engine);

  final Store store;
  final Engine engine;

  void _add(
    String log,
    String kind, {
    String? id,
    String? target,
    Json body = const {},
    Json base = const {},
    int? version,
  }) {
    store.add(log, kind, id: id, target: target, body: body, base: base, version: version);
    engine.run();
  }

  /// The version on the server. A row that only this device knows has none yet.
  int? _version(String log, [String? target]) {
    final server = store.serverLog(log);
    if (server == null || target == null) {
      return server?['lock_version'] as int?;
    }
    return [
          for (final rows in (server['items'] as Json).values) ...(rows as List).cast<Json>(),
          ...(server['photos'] as List).cast<Json>(),
          ...(server['voice_notes'] as List).cast<Json>(),
        ].where((one) => one['id'] == target).firstOrNull?['lock_version']
        as int?;
  }

  // ---- a new log

  String _create(Project project, Json body, {String? id}) {
    final log = id ?? newId();
    store.add(
      log,
      'create',
      id: log,
      body: {'project_id': project.id, ...body},
      base: {
        'project': {'id': project.id, 'code': project.code, 'name_bn': project.nameBn, 'name_en': project.nameEn},
      },
    );
    return log;
  }

  /// A day without work, or a log that is typed. Neither uses the AI.
  String createByHand(
    Project project, {
    required String date,
    String shift = 'full_day',
    String? language,
    String? noWork,
    num? hoursLost,
    String? note,
    bool carry = false,
  }) {
    final log = _create(project, {
      'date': date,
      'shift': shift,
      'language': ?language,
      if (noWork != null) ...{
        'log_type': 'no_work',
        'no_work_reason': noWork,
        'hours_lost': ?hoursLost,
      } else
        'manual': true,
      if (note != null && note.trim().isNotEmpty) 'capture_notes': note.trim(),
      if (carry) 'carry_forward': true,
    });
    engine.run();
    return log;
  }

  /// Hands over what was captured. [into] is the log that gets more recordings and photos. Then the AI makes a draft,
  /// or with [write] the person types the log.
  String finish(
    String capture, {
    Project? project,
    String? into,
    String? date,
    String shift = 'full_day',
    String? language,
    String note = '',
    bool carry = false,
    bool process = true,
    bool write = false,
  }) {
    final log = into ?? capture;
    store.together(() {
      if (into == null) {
        _create(project!, {
          'date': date,
          'shift': shift,
          'language': ?language,
          if (note.trim().isNotEmpty) 'capture_notes': note.trim(),
          if (carry) 'carry_forward': true,
        }, id: capture);
        if (write) {
          store.add(log, 'write');
        }
      } else if (note.trim().isNotEmpty) {
        store.add(log, 'note', body: {'text': note.trim()});
      }
      final media = store.media(capture);
      if (into != null) {
        store.joinMedia(capture, into);
      }
      for (final one in media.where((one) => one.ready)) {
        store.add(log, 'upload', target: one.id);
      }
      if (process && !write) {
        store.add(log, 'process');
      }
      store.removeCapture(capture);
    });
    engine.run();
    return log;
  }

  /// What the person agreed to is said with it, because the service may change before this arrives.
  void agree({required bool free}) => settings({'ai_consent': true, 'ai_consent_free': free});

  /// The permission may be given without a network. It is sent before the log.
  void settings(Json change) {
    store.together(() {
      store.setFact('settings_waiting', jsonEncode({...?store.jsonFact('settings_waiting'), ...change}));
      final me = store.jsonFact('me');
      if (me != null) {
        (me['user'] as Json).addAll({...change}..remove('ai_consent_free'));
        store.setFact('me', jsonEncode(me));
      }
    });
    engine.run();
  }

  // ---- the log

  void process(String log) => _add(log, 'process');
  void write(String log) => _add(log, 'write');

  void delete(String log) {
    if (store.changes(log).any((change) => change.kind == 'create') && store.serverLog(log) == null) {
      // Nobody else knows it.
      store.giveUp(log);
      return;
    }
    store.giveUp(log);
    _add(log, 'delete');
  }

  void patch(Log log, Json values) {
    values.removeWhere((field, value) => same(log.json[field], value));
    if (values.isNotEmpty) {
      _add(
        log.id,
        'patch',
        body: values,
        base: {for (final field in values.keys) field: log.json[field]},
        version: _version(log.id),
      );
    }
  }

  void _decide(Log log, String kind, [Json body = const {}]) => _add(
    log.id,
    kind,
    body: body,
    base: {'seen': contentOf(log.json), 'revision': log.revision},
    version: _version(log.id),
  );

  void submit(Log log) => _decide(log, 'submit');
  void approve(Log log) => _decide(log, 'approve');
  void reopen(Log log) => _decide(log, 'reopen');
  void sendBack(Log log, String note) => _decide(log, 'return', {'note': note});

  // ---- rows

  void addRow(Log log, String section, Json data) =>
      _add(log.id, 'item_add', target: newId(), body: {'section': section, 'data': data});

  void editRow(Log log, Json row, Json values) {
    final before = row['data'] as Json;
    final data = {
      for (final MapEntry(:key, :value) in values.entries)
        if (!same(before[key], value)) key: value,
    };
    if (data.isEmpty) {
      return checkRow(log, row);
    }
    _add(
      log.id,
      'item_edit',
      target: row['id'] as String,
      body: {'data': data, 'needs_check': false},
      base: {for (final field in data.keys) field: before[field]},
      version: _version(log.id, row['id'] as String) ?? 1,
    );
  }

  /// "This is right"
  void checkRow(Log log, Json row) {
    if (row['needs_check'] == true) {
      _add(
        log.id,
        'item_edit',
        target: row['id'] as String,
        body: {'needs_check': false},
        version: _version(log.id, row['id'] as String) ?? 1,
      );
    }
  }

  void deleteRow(Log log, String row) => _add(log.id, 'item_delete', target: row);

  void orderRows(Log log, String section, List<String> ids) =>
      _add(log.id, 'item_order', body: {'section': section, 'ids': ids});

  // ---- photos and recordings that have arrived

  /// [kind] is photos or voice_notes.
  void orderMedia(Log log, String kind, List<String> ids) =>
      _add(log.id, 'media_order', body: {'kind': kind, 'ids': ids});

  void editPhoto(Log log, Photo photo, Json values) {
    values.removeWhere((field, value) => same(photo.json[field], value));
    if (values.isNotEmpty) {
      _add(
        log.id,
        'photo_edit',
        target: photo.id,
        body: values,
        base: {for (final field in values.keys) field: photo.json[field]},
        version: _version(log.id, photo.id),
      );
    }
  }

  void deletePhoto(Log log, Photo photo) => _add(log.id, 'photo_delete', target: photo.id);

  void editWords(Log log, VoiceNote voice, String words) => _add(
    log.id,
    'voice_edit',
    target: voice.id,
    body: {'transcript': words},
    base: {'transcript': voice.transcript},
    version: _version(log.id, voice.id),
  );

  void deleteVoice(Log log, VoiceNote voice) => _add(log.id, 'voice_delete', target: voice.id);
}
