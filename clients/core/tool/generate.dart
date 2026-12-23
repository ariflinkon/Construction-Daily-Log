/// Writes the API client and the texts from their one source:
///   docs/openapi.yaml                 → lib/src/api.g.dart
///   resources/js/lang, clients/lang   → lib/src/texts.g.dart
///
///   cd clients/core && dart run tool/generate.dart
///
/// A test runs it with `check` and fails when the files are older than their source.
library;

import 'dart:io';

import 'package:yaml/yaml.dart';

void main(List<String> arguments) {
  final root = Directory.current.uri.resolve('../../');
  final files = {
    'lib/src/api.g.dart': client(
      loadYaml(File.fromUri(root.resolve('docs/openapi.yaml')).readAsStringSync()) as YamlMap,
    ),
    'lib/src/texts.g.dart': texts(root),
  };
  for (final MapEntry(key: path, value: text) in files.entries) {
    if (!arguments.contains('check')) {
      File(path).writeAsStringSync(text);
    } else if (_plain(File(path).readAsStringSync()) != _plain(text)) {
      stderr.writeln('$path is out of date. Run: dart run tool/generate.dart');
      exitCode = 1;
    }
  }
}

/// The files are formatted afterwards, which moves spaces, commas and brackets.
String _plain(String text) => text.replaceAll(RegExp(r'[\s,]'), '');

const head = '// Made by tool/generate.dart. Do not change by hand.\n// ignore_for_file: type=lint\n';

// ---- Texts

String texts(Uri root) {
  Map<String, String> read(String file) => {
    for (final line in RegExp(
      r"""^\s+'([\w.]+)':\s*(?:'((?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*)"),$""",
      multiLine: true,
    ).allMatches(File.fromUri(root.resolve(file)).readAsStringSync()))
      line[1]!: (line[2] ?? line[3])!.replaceAll(r"\'", "'").replaceAll(r'\"', '"'),
  };
  final out = StringBuffer(head);
  final all = {
    for (final locale in ['bn', 'en'])
      locale: {...read('resources/js/lang/$locale.ts'), ...read('clients/lang/$locale.ts')},
  };
  final odd = {
    ...all['bn']!.keys,
    ...all['en']!.keys,
  }.where((key) => !all['bn']!.containsKey(key) || !all['en']!.containsKey(key));
  if (odd.isNotEmpty) {
    throw StateError('Only in one language: $odd');
  }
  for (final MapEntry(key: locale, value: words) in all.entries) {
    out.writeln('\nconst $locale = <String, String>{');
    for (final key in words.keys.toList()..sort()) {
      out.writeln('  ${quote(key)}: ${quote(words[key]!)},');
    }
    out.writeln('};');
  }
  return out.toString();
}

String quote(String text) =>
    "'${text.replaceAll(r'\', r'\\').replaceAll("'", r"\'").replaceAll(r'$', r'\$').replaceAll('\n', r'\n')}'";

// ---- API

/// Money, people, store, contracts and papers (docs/WORKS.md) are on the web. The apps have no pages for them.
final _webOnly = RegExp(
  '^/(kinds|records|choices|prefill|record-files|figures|records-file|books|templates|boq|papers|options|portals|keys|webhooks|push-key|push-devices|timeline|weather)'
  r'\b|^/projects/\{project\}/(handover|template|boq)$|^/photos/\{photo\}/marke?[ds]$',
);

String client(YamlMap whole) {
  final paths = {
    for (final MapEntry(:key, :value) in (whole['paths'] as YamlMap).entries)
      if (!_webOnly.hasMatch(key as String)) key: value,
  };
  final all = (whole['components'] as YamlMap)['schemas'] as YamlMap;
  final used = <String>{};
  void look(Object? at) {
    if (at is Map) {
      if (at[r'$ref'] case final String ref when ref.startsWith('#/components/schemas/')) {
        final name = ref.split('/').last;
        if (used.add(name)) {
          look(all[name]);
        }
      }
      at.values.forEach(look);
    } else if (at is List) {
      at.forEach(look);
    }
  }

  look(paths);
  final out = StringBuffer(head)..write("part of 'client.dart';\n");
  final types = StringBuffer();
  final schemas = {
    for (final MapEntry(:key, :value) in all.entries)
      if (used.contains(key)) key as String: value as YamlMap,
  };
  final names = {
    for (final MapEntry(:key, :value) in schemas.entries)
      if (value['type'] == 'object') key,
  };

  String upper(String text) =>
      text.split(RegExp('[_-]')).map((part) => part[0].toUpperCase() + part.substring(1)).join();
  String lower(String text) => upper(text).replaceFirstMapped(RegExp('^.'), (first) => first[0]!.toLowerCase());

  /// The Dart type of a schema, and how to read it from decoded JSON.
  late (String, String Function(String)) Function(Object?, String) type;

  void object(String name, YamlMap schema) {
    final fields = StringBuffer();
    for (final MapEntry(:key, :value) in (schema['properties'] as YamlMap).entries) {
      final (dart, read) = type(value, '$name${upper((key as String).replaceAll('.', '_'))}');
      fields.writeln("  $dart get ${lower(key.replaceAll('.', '_'))} => ${read("json['$key']")};");
    }
    types.writeln('\nextension type const $name(Json json) {\n$fields}');
  }

  type = (raw, name) {
    final schema = raw! as YamlMap;
    if (schema[r'$ref'] case final String ref) {
      final to = ref.split('/').last;
      final target = schemas[to]!;
      return target.containsKey('enum') || target.containsKey('oneOf')
          ? type(target, to)
          : (to, (at) => '$to($at as Json)');
    }
    if (schema['oneOf'] case final YamlList choices) {
      final real = choices.where((choice) => (choice as YamlMap)['type'] != 'null').toList();
      if (real.length > 1) {
        return ('Json', (at) => '$at as Json');
      }
      final (dart, read) = type(real.single, name);
      return ('$dart?', (at) => '$at == null ? null : ${read(at)}');
    }
    if (schema.containsKey('const')) {
      return schema['const'] is bool ? ('bool', (at) => '$at as bool') : ('String', (at) => '$at as String');
    }
    final given = schema['type'];
    final kinds = given is YamlList ? given.toList() : [given];
    final maybe = kinds.contains('null') || ((schema['enum'] as YamlList?)?.contains(null) ?? false) ? '?' : '';
    final kind = kinds.firstWhere((one) => one != 'null', orElse: () => null);
    switch (kind) {
      case 'string' || null:
        return ('String$maybe', (at) => '$at as String$maybe');
      case 'integer':
        return ('int$maybe', (at) => '($at as num$maybe)$maybe.toInt()');
      case 'number':
        return ('num$maybe', (at) => '$at as num$maybe');
      case 'boolean':
        return ('bool$maybe', (at) => '$at as bool$maybe');
      case 'array':
        final (dart, read) = type(schema['items'], '${name}Item');
        return (
          'List<$dart>$maybe',
          (at) => maybe.isEmpty
              ? '[for (final one in $at as List) ${read('one')}]'
              : '$at == null ? null : [for (final one in $at as List) ${read('one')}]',
        );
      case 'object':
        if (schema['properties'] == null) {
          return ('Json$maybe', (at) => '$at as Json$maybe');
        }
        if (names.add(name)) {
          object(name, schema);
        }
        return maybe.isEmpty
            ? (name, (at) => '$name($at as Json)')
            : ('$name?', (at) => '$at == null ? null : $name($at as Json)');
    }
    throw StateError('Unknown schema: $schema');
  };

  for (final MapEntry(:key, :value) in schemas.entries) {
    if (value['type'] == 'object' && key != 'Error') {
      object(key, value);
    }
  }

  out.writeln('\n/// Every address of the API. A refusal is thrown as [ApiError].');
  out.writeln(
    'mixin Api {\n  Future<T> call<T>(String method, String path, T Function(Object? data) read, {Json? body, Map<String, Object?> query, String? key, bool open, bool signed});',
  );
  out.writeln(
    '  Future<Uint8List> file(String path, {Map<String, Object?> query});\n  Future<Upload> part(String path, Uint8List bytes);',
  );
  final common = (whole['components'] as YamlMap)['parameters'] as YamlMap;
  for (final MapEntry(key: path, value: operations as YamlMap) in paths.entries) {
    for (final MapEntry(key: method as String, value: raw) in operations.entries) {
      final operation = raw as YamlMap;
      final id = operation['operationId'] as String;
      if (id == 'signedFile' || id == 'setCompanyImage') {
        continue;
      }
      final parameters = [
        for (final one in operation['parameters'] as YamlList? ?? YamlList())
          (one as YamlMap)[r'$ref'] is String ? common[(one[r'$ref'] as String).split('/').last] as YamlMap : one,
      ];
      final inPath = [
        for (final one in parameters)
          if (one['in'] == 'path') one['name'] as String,
      ];
      final inQuery = [
        for (final one in parameters)
          if (one['in'] == 'query') one,
      ];
      final address = "'${path.replaceAllMapped(RegExp(r'\{(\w+)\}'), (match) => '\$${match[1]}')}'";
      String of(YamlMap one) => (one['schema'] as YamlMap)['type'] == 'integer' ? 'int' : 'String';
      final ask = [
        for (final one in inQuery)
          one['required'] == true
              ? 'required ${of(one)} ${lower(one['name'] as String)}'
              : '${of(one)}? ${lower(one['name'] as String)}',
      ];
      final query = inQuery.isEmpty
          ? ''
          : ', query: {${inQuery.map((one) => "'${one['name']}': ${lower(one['name'] as String)}").join(', ')}}';
      final said = '  /// ${operation['summary']}';
      final content = ((operation['responses'] as YamlMap).entries.first.value as YamlMap)['content'] as YamlMap;
      if (id == 'uploadPart') {
        out.writeln(
          '$said\n  Future<Upload> $id(String upload, int number, Uint8List bytes) => part($address, bytes);',
        );
        continue;
      }
      final before = [for (final name in inPath) name == 'number' ? 'int $name' : 'String $name'];
      if (!content.containsKey('application/json')) {
        out.writeln(
          "$said\n  Future<Uint8List> $id(${[...before, if (ask.isNotEmpty) '{${ask.join(', ')}}'].join(', ')}) => file($address$query);",
        );
        continue;
      }
      final body = operation['requestBody'] != null;
      final signed = parameters.any((one) => one['name'] == 'X-App-Signature');
      final open = operation['security'] is YamlList && (operation['security'] as YamlList).isEmpty;
      if (parameters.any((one) => one['name'] == 'Idempotency-Key')) {
        ask.insert(0, 'required String key');
      }
      final data =
          ((((content['application/json'] as YamlMap)['schema'] as YamlMap)['properties'] as YamlMap)['data']
              as YamlMap);
      final (dart, read) = data['type'] == 'null'
          ? ('void', (String at) => 'null')
          : type(data, upper(id.replaceFirstMapped(RegExp('^.'), (first) => first[0]!.toUpperCase())));
      out.writeln(
        '$said\n  Future<$dart> $id(${[...before, if (body) 'Json body', if (ask.isNotEmpty) '{${ask.join(', ')}}'].join(', ')}) => '
        "call('${method.toUpperCase()}', $address, (data) => ${read('data')}"
        "${body ? ', body: body' : ''}$query${ask.contains('required String key') ? ', key: key' : ''}${open ? ', open: true' : ''}${signed ? ', signed: true' : ''});",
      );
    }
  }
  out.writeln('}');
  return '$out$types';
}
