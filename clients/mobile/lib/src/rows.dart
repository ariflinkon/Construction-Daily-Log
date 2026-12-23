import 'base.dart';
import 'form.dart';

/// The list of words that a choice belongs to.
const _groups = {
  'work_done.status': 'work_status',
  'equipment.condition': 'condition',
  'issues.type': 'issue_type',
  'safety.type': 'safety_type',
};

/// Numbers that a reader expects. When nobody said them, the row says so instead of staying silent.
const _expected = {
  'manpower': ['count'],
  'materials': ['received', 'used'],
};

List<FieldRule> rulesOf(AppConfig config, String section) => [
  for (final rule in (config.json['sections'] as Json)[section] as List) FieldRule(rule as Json),
];

/// The words of a row: what it is about, and the rest.
({String title, List<String> rest}) rowText(Texts t, String section, Json row, List<FieldRule> rules) {
  final title = rules.firstWhere((rule) => rule.type == 'text' && rule.required).name;
  final unit = row['unit'] == null ? '' : ' ${t.label('units', row['unit'] as String)}';
  final rest = <String>[];
  for (final rule in rules) {
    final name = rule.name;
    final Object? value = row[name];
    if (name == title || name == 'unit' || rule.type == 'bool') {
      continue;
    }
    final label = t.label('fields', name);
    if (value == null) {
      if (_expected[section]?.contains(name) ?? false) {
        rest.add('$label: ${t('log.not_mentioned')}');
      }
    } else if (rule.type == 'enum') {
      rest.add(t.label(_groups['$section.$name']!, value as String));
    } else if (rule.type == 'text') {
      rest.add('$label: $value');
    } else {
      final end = name == 'progress_percent'
          ? '%'
          : const {'quantity', 'received', 'used'}.contains(name)
          ? unit
          : '';
      rest.add('$label: ${t.amount(value as num)}$end');
    }
  }
  return (title: '${row[title] ?? ''}', rest: rest);
}

/// The form of a row, built from the same table as the server's checks.
List<Field> rowFields(Texts t, AppConfig config, String section) => [
  for (final rule in rulesOf(config, section))
    switch (rule.type) {
      'enum' => Field(
        rule.name,
        t.label('fields', rule.name),
        kind: Input.choice,
        optional: !rule.required,
        options: choices(t, _groups['$section.${rule.name}']!, rule.options!),
      ),
      'bool' => Field(rule.name, t('log.resolved'), kind: Input.check),
      'text' => Field(
        rule.name,
        t.label('fields', rule.name),
        optional: !rule.required,
        max: rule.max!,
        kind: rule.max! >= 300 ? Input.area : Input.text,
        suggestions: rule.name == 'unit' ? [for (final unit in config.units) t.label('units', unit)] : const [],
      ),
      _ => Field(
        rule.name,
        '${t.label('fields', rule.name)}${rule.name == 'progress_percent' ? ' (%)' : ''}',
        kind: Input.number,
        optional: !rule.required,
      ),
    },
];

/// "ব্যাগ" is kept as "bag", so that totals and the other language agree.
Json readRow(Texts t, AppConfig config, Json values) {
  final unit = (values['unit'] as String?)?.toLowerCase();
  final known = config.units.where((one) => t.label('units', one).toLowerCase() == unit).firstOrNull;
  return {
    ...values,
    if (values['resolved'] == null && values.containsKey('resolved')) 'resolved': false,
    'unit': ?known,
  };
}

Json showRow(Texts t, Json row) => {...row, if (row['unit'] != null) 'unit': t.label('units', row['unit'] as String)};
