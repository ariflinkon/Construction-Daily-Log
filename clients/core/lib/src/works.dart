import 'dart:convert';

import 'client.dart';
import 'engine.dart';
import 'store.dart';
import 'text.dart';
import 'util.dart';

/// A question to the server whose last answer stays on this device, so the page also opens without a network.
class Ask<T> {
  const Ask(this.name, this.load);

  /// Everything the answer depends on, the language too.
  final String name;
  final Future<T> Function(Client client) load;
}

/// Everything beside the daily log: money, people, store, contracts, papers and reports (docs/WORKS.md).
class Works {
  Works(this.client, this.store, this.engine, this.locale);

  final Client client;
  final Store store;
  final Engine engine;
  final String Function() locale;

  Ask<T> _ask<T>(List<Object?> about, Future<T> Function(Client client) load) =>
      Ask([locale(), ...about].join('|'), load);

  /// The answer of the last time, and when that was.
  (T, String)? kept<T>(Ask<T> ask) {
    final row = store.answer(ask.name);
    // The types of the API are only names for what jsonDecode gives.
    return row == null ? null : (jsonDecode(row.$1) as T, row.$2);
  }

  Future<T> fresh<T>(Ask<T> ask) async {
    final value = await ask.load(client);
    store.putAnswer(ask.name, jsonEncode(value));
    return value;
  }

  Future<T> freshOrKept<T>(Ask<T> ask) async {
    try {
      return await fresh(ask);
    } on ApiError catch (error) {
      return error.passing ? kept(ask)?.$1 ?? (throw error) : throw error;
    }
  }

  Ask<Kinds> kinds() => _ask(['kinds'], (client) => client.kinds());
  Ask<Figures> figures() => _ask(['figures'], (client) => client.figures());
  Ask<Templates> templates() => _ask(['templates'], (client) => client.templates());
  Ask<Record> record(String id) => _ask(['record', id], (client) => client.record(id));
  Ask<RecordHistory> history(String id, int version) =>
      _ask(['history', id, version], (client) => client.recordHistory(id));
  Ask<Team> people() => _ask(['people'], (client) => client.members());

  Ask<Records> records(Filter which) => _ask(['records', which], (client) => which.load(client));

  /// Every one of a kind in one project. A plan is only right when it is whole.
  Ask<Records> every(String kind, String? project, {String? ref}) => _ask(['every', kind, project, ref], (
    client,
  ) async {
    final all = <Json>[];
    for (String? next = ''; next != null;) {
      final page = await client.records(kind: kind, projectId: project, refId: ref, cursor: next.isEmpty ? null : next);
      all.addAll([for (final one in page.items) one.json]);
      next = page.nextCursor;
    }
    return Records({'items': all, 'next_cursor': null});
  });

  Ask<Figure> figure(String name, {String? project, String? from, String? to, String? subject}) => _ask([
    'figure',
    name,
    project,
    from,
    to,
    subject,
  ], (client) => client.figure(name, projectId: project, from: from, to: to, subjectId: subject));

  Ask<Timeline> photos(String project, {String? from, String? to, String? category}) => _ask([
    'photos',
    project,
    from,
    to,
    category,
  ], (client) => client.timeline(projectId: project, from: from, to: to, category: category));

  Ask<Weather> weather(String project, String day) =>
      _ask(['weather', project, day], (client) => client.weather(projectId: project, from: day, to: day));

  Ask<Choices> choices(List<String> kinds, String? project) => _ask([
    'choices',
    kinds.join(','),
    project,
  ], (client) => client.choices(kinds: kinds.join(','), projectId: project));

  Ask<Prefill> prefill(String kind, {String? project, String? from, String? template, String? language}) => _ask([
    'prefill',
    kind,
    project,
    from,
    template,
    language,
  ], (client) => client.prefill(kind: kind, projectId: project, fromId: from, template: template, language: language));

  /// Sends a new paper, or keeps it here until there is a network. Null means that it waits.
  Future<Record?> create(String id, Json body, {required String title, List<Attachment> files = const []}) async {
    store.keepPaper(id, body, title: title, files: files);
    try {
      return await engine.sendPaper(id);
    } on ApiError catch (error) {
      if (error.passing) {
        return null;
      }
      // The person corrects it in the form. Only a file was refused when the record is there already.
      final made = store.paper(id)?.record;
      store.dropPaper(id);
      if (made == null) {
        rethrow;
      }
      return client.record(made);
    }
  }

  /// A change of one record. The page of it shows the answer at once.
  Future<Record> put(Future<Record> Function(Client client) work) => change((client) async {
    final answer = await work(client);
    store.putAnswer(record(answer.id).name, jsonEncode(answer));
    return answer;
  });

  /// A change on the server. Every open list asks again afterwards.
  Future<T> change<T>(Future<T> Function(Client client) work) async {
    final answer = await work(client);
    store.round.value++;
    return answer;
  }

  /// Which parts the package has.
  bool has(String part) => store.me?.access.parts[part] == true;
}

/// Which records a list shows.
class Filter {
  const Filter(this.kind, {this.project, this.status, this.from, this.to, this.words, this.party, this.ref});

  final String kind;
  final String? project, status, from, to, words, party, ref;

  bool get any => [project, status, from, to, words, party, ref].nonNulls.isNotEmpty;

  Future<Records> load(Client client, [String? cursor]) => client.records(
    kind: kind,
    projectId: project,
    status: status,
    from: from,
    to: to,
    q: words,
    partyId: party,
    refId: ref,
    cursor: cursor,
  );

  @override
  String toString() => [kind, project, status, from, to, words, party, ref].join('/');
}

// ---- how values are read and written

const _money = {'money', 'signedmoney', 'rate'};
const _numbers = {..._money, 'qty', 'signed', 'number', 'int', 'percent', 'coord', 'share'};

bool isMoney(String type) => _money.contains(type);
bool isNumber(String type) => _numbers.contains(type);

/// What nobody types: worked out by the server, or put there by another page.
const silentTypes = {'uuid', 'share', 'coord', 'list'};

const workUnits = ['bag', 'cft', 'kg', 'litre', 'm', 'm2', 'm3', 'pcs', 'rft', 'sft', 'ton', 'trip', 'truck'];

/// What can be made out of a record next: a bill out of a work order, a payment out of a bill.
const nextKinds = {
  'requisition': ['quote', 'order'],
  'quote': ['order'],
  'order': ['grn', 'payment'],
  'grn': ['payment'],
  'subcontract': ['subbill'],
  'subbill': ['payment'],
  'quotation': ['invoice', 'quotation'],
  'bill': ['collection', 'price_adjustment'],
  'invoice': ['collection'],
  'sale': ['collection'],
  'boq': ['rate_analysis', 'measurement'],
  'equipment': ['equipment_use'],
  'checklist_form': ['checklist'],
  'drawing': ['drawing'],
};

bool isEmptyValue(Object? value) => value == null || value == '' || (value is List && value.isEmpty);

/// Two places at most, and none for a whole number.
num rounded(num value, [int places = 2]) {
  final short = num.parse(value.toStringAsFixed(places));
  return short == short.truncate() ? short.toInt() : short;
}

/// Any value of any kind of record or report, as people read it.
String show(Texts t, String type, Object? value, {KindField? field, Json refs = const {}, Json words = const {}}) {
  if (isEmptyValue(value)) {
    return type == 'sign' ? '' : '—';
  }
  String title(Object? id) => (refs[id] as Json?)?['title'] as String? ?? '—';
  String amount(num places) {
    final number = value is num ? value : num.tryParse('$value');
    return number == null ? '$value' : t.amount(rounded(number, places.toInt()));
  }

  switch (type) {
    case 'money' || 'signedmoney' || 'rate':
      return amount(2);
    case 'qty' || 'signed' || 'number' || 'int':
      return amount(6);
    case 'percent':
      return '${amount(4)}%';
    case 'date':
      return t.date('$value');
    case 'month':
      return t.month('$value-15');
    case 'pick' || 'status':
      return field?.options?.where((one) => one.value == value).firstOrNull?.label ??
          words[value] as String? ??
          '$value';
    case 'check':
      return t(value == true ? 'common.yes' : 'common.no');
    case 'unit':
      return t.label('units', '$value');
    case 'ref' || 'person' || 'project':
      return title(value);
    case 'refs':
      return (value! as List).map(title).join(', ');
    default:
      // What a person typed stays as it is.
      return value is List ? value.join(', ') : '$value';
  }
}

/// With the sign of the taka in front.
String taka(Texts t, num value) => '${value < 0 ? '−' : ''}৳${t.amount(rounded(value.abs()))}';

/// The amount of a line while somebody types it. The server works it out again.
num? lineSum(Object? qty, Object? rate) {
  final (a, b) = (readNumber('${qty ?? ''}'), readNumber('${rate ?? ''}'));
  return a.value == null || b.value == null ? null : rounded(a.value! * b.value!);
}

/// Large sums the way people here say them: 2.5 lakh, 1.2 crore.
String shortSum(Texts t, num value, String? unit) {
  final size = value.abs();
  final (part, word) = unit == 'percent'
      ? (value, '%')
      : size >= 1e7
      ? (value / 1e7, ' ${t('chart.crore')}')
      : size >= 1e5
      ? (value / 1e5, ' ${t('chart.lakh')}')
      : (value, '');
  return '${t.amount(rounded(part, 1))}$word';
}

/// A round top for the scale of a chart, and the lines below it.
List<num> chartScale(num low, num high) {
  final span = (high > 0 ? high : 0) - (low < 0 ? low : 0);
  final rough = (span == 0 ? 1 : span) / 4;
  var power = 1.0;
  while (power * 10 <= rough) {
    power *= 10;
  }
  while (power > rough) {
    power /= 10;
  }
  final step = [1, 2, 2.5, 5, 10].map((times) => times * power).firstWhere((size) => size >= rough * 0.999999);
  final (first, last) = (((low < 0 ? low : 0) / step).floor(), ((high > 0 ? high : 0) / step).ceil());
  // Nothing but zeros still needs a height.
  if (first == last) {
    return [0, 1];
  }
  return [for (var at = first; at <= last; at++) rounded(at * step, 6)];
}

// ---- concrete and bars

/// A bag of cement is 50 kg and fills 1.25 cubic feet.
const cftInCubicMetre = 35.3147;
const concreteMixes = ['1:1:2', '1:1.5:3', '1:2:4', '1:2.5:5', '1:3:6'];

typedef Concrete = ({int bags, num exact, num sand, num stone, num water, num m3});

/// What a volume of concrete needs. [cft] is wet; dry materials take [dry] times the room. [waste] is in percent, and
/// [water] is kilograms for each kilogram of cement.
Concrete concreteFor(num cft, String mix, {required num dry, required num waste, required num water}) {
  final [cement, sand, stone] = mix.split(':').map(num.parse).toList();
  final part = cft * dry * (1 + waste / 100) / (cement + sand + stone);
  final bags = part * cement / 1.25;
  return (
    bags: rounded(bags, 4).ceil(),
    exact: rounded(bags),
    sand: rounded(part * sand, 1),
    stone: rounded(part * stone, 1),
    water: rounded(bags * 50 * water, 0),
    m3: rounded(cft / cftInCubicMetre),
  );
}

/// Kilograms of a length of bar: d² / 162.2 for each metre, the same as on the server.
num barWeight(num dia, num metres) => rounded(metres * dia * dia / 162.2, 3);

// ---- a BOQ out of Excel

const boqColumns = ['item_no', 'group', 'about', 'unit', 'qty', 'rate'];

String _cell(Object? cell) => cell == null ? '' : '$cell'.trim();

num? _numberIn(Object? cell) => cell is num
    ? cell
    : readNumber(_cell(cell).replaceFirst(RegExp(r'^(?:tk|bdt|৳)\.?\s*', caseSensitive: false), '')).value;

/// The lines that have a quantity. A line of words alone is the heading of those below it.
({List<Json> rows, int left}) boqRows(List<List<Object?>> rows, int? head, Map<String, int?> which) {
  Object? at(List<Object?> row, String name) {
    final column = which[name];
    return column == null || column >= row.length ? null : row[column];
  }

  String? cut(String text, int most) =>
      text.isEmpty ? null : text.substring(0, text.length < most ? text.length : most);
  final out = <Json>[];
  var left = 0;
  String? group;
  for (final row in rows.skip(head == null ? 0 : head + 1)) {
    final about = _cell(at(row, 'about')), unit = _cell(at(row, 'unit')), qty = _numberIn(at(row, 'qty'));
    if (about.isNotEmpty && qty != null && qty > 0 && unit.isNotEmpty) {
      final own = _cell(at(row, 'group'));
      out.add({
        'item_no': cut(_cell(at(row, 'item_no')), 40),
        'group': cut(own.isEmpty ? group ?? '' : own, 160),
        'about': cut(about, 1000),
        'unit': cut(unit, 20),
        'qty': qty,
        'rate': _numberIn(at(row, 'rate')),
      });
    } else if (about.isNotEmpty && qty == null) {
      group = about;
    } else if (row.any((cell) => cell != null)) {
      left++;
    }
  }
  return (rows: out, left: left);
}

// ---- the plan

int dayNumber(String date) => DateTime.parse('${date}T00:00:00Z').millisecondsSinceEpoch ~/ Duration.millisecondsPerDay;

String dateOfDay(int day) => DateTime.fromMillisecondsSinceEpoch(
  day * Duration.millisecondsPerDay,
  isUtc: true,
).toIso8601String().substring(0, 10);

/// The first day a plan has to show, how many there are, and where its months begin.
({int from, int days, List<({int at, String date})> months}) planSpan(
  List<RecordLine> activities,
  List<RecordLine> milestones,
  String today,
) {
  final dates = [
    today,
    for (final one in activities)
      for (final name in const ['starts', 'ends', 'base_starts', 'base_ends'])
        if (one.data[name] case final String date) date,
    for (final one in milestones)
      if (one.data['date'] case final String date) date,
  ]..sort();
  final (from, to) = (dayNumber(dates.first) - 3, dayNumber(dates.last) + 14);
  return (
    from: from,
    days: to - from,
    months: [
      for (var day = from; day <= to; day++)
        if (day == from || dateOfDay(day).endsWith('-01')) (at: day - from, date: dateOfDay(day)),
    ],
  );
}
