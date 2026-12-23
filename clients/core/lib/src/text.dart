import 'texts.g.dart' as words;
import 'util.dart';

const _bangla = '০১২৩৪৫৬৭৮৯';

String banglaDigits(String text) => text.replaceAllMapped(RegExp('[0-9]'), (digit) => _bangla[int.parse(digit[0]!)]);

String englishDigits(String text) => text.replaceAllMapped(RegExp('[০-৯]'), (digit) => '${_bangla.indexOf(digit[0]!)}');

/// 1,20,000 the way Bangladesh writes it. Fractions stay as they are.
String grouped(num value) {
  final parts = (value.abs() == value.abs().truncate() ? value.abs().toInt() : value.abs()).toString().split('.');
  final whole = parts.first;
  final last = whole.length > 3 ? whole.substring(whole.length - 3) : whole;
  final front = whole.length > 3
      ? whole.substring(0, whole.length - 3).replaceAllMapped(RegExp(r'\B(?=(\d{2})+$)'), (_) => ',')
      : '';
  return '${value < 0 ? '-' : ''}${front.isEmpty ? '' : '$front,'}$last${parts.length > 1 ? '.${parts[1]}' : ''}';
}

/// What somebody typed, in either digits and with commas. [good] is false for something that is no number.
({num? value, bool good}) readNumber(String text) {
  final plain = englishDigits(text).replaceAll(RegExp(r'[,\s]'), '');
  if (plain.isEmpty) {
    return (value: null, good: true);
  }
  return RegExp(r'^\d*\.?\d+$|^\d+\.$').hasMatch(plain)
      ? (value: num.parse(plain), good: true)
      : (value: null, good: false);
}

/// Text, numbers and dates in one language and one kind of digits. The same words as the web app.
class Texts {
  const Texts(this.locale, this.digits);

  final String locale;
  final String digits;

  bool get isBangla => locale != 'en';

  Map<String, String> get _words => isBangla ? words.bn : words.en;

  String num_(Object value) => digits == 'bn' ? banglaDigits('$value') : englishDigits('$value');

  /// Only counts change their digits. A name, an address or a report number stays as it was written.
  String call(String key, [Map<String, Object> values = const {}]) {
    final text = _words[key] ?? (throw ArgumentError('No text: $key'));
    return (key.startsWith('digits.') ? text : num_(text)).replaceAllMapped(RegExp(r'\{(\w+)\}'), (place) {
      final value = values[place[1]];
      return value == null
          ? place[0]!
          : value is num
          ? num_(value)
          : '$value';
    });
  }

  /// For keys built from data. Falls back to the raw word, so nothing is ever blank.
  String label(String group, String? value) => value == null ? '' : _words['$group.$value'] ?? value;

  String amount(num value) => num_(grouped(value));

  /// In the language of the app when there is a name in it.
  String project(String bn, String? en) => isBangla ? bn : en ?? bn;

  static const _months = {
    'bn': [
      'জানুয়ারি',
      'ফেব্রুয়ারি',
      'মার্চ',
      'এপ্রিল',
      'মে',
      'জুন',
      'জুলাই',
      'আগস্ট',
      'সেপ্টেম্বর',
      'অক্টোবর',
      'নভেম্বর',
      'ডিসেম্বর',
    ],
    'en': [
      'January',
      'February',
      'March',
      'April',
      'May',
      'June',
      'July',
      'August',
      'September',
      'October',
      'November',
      'December',
    ],
  };
  static const _days = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

  /// A bare date means that day in Bangladesh, wherever the phone is.
  static DateTime _at(String at) =>
      at.length == 10 ? DateTime.parse('${at}T00:00:00Z') : DateTime.parse(at).toUtc().add(dhaka);

  String _month(DateTime at, {bool short = false}) {
    final name = _months[isBangla ? 'bn' : 'en']![at.month - 1];
    return short && !isBangla ? name.substring(0, 3) : name;
  }

  String date(String at) => num_('${_at(at).day} ${_month(_at(at))} ${_at(at).year}');
  String month(String at) => num_('${_month(_at(at))} ${_at(at).year}');
  String weekday(DateTime at) => label('weekdays', _days[at.weekday - 1]);
  String day(String at) => num_('${weekday(_at(at))}, ${_at(at).day} ${_month(_at(at), short: true)}');

  String time(String at) {
    final time = _at(at);
    final hour = time.hour % 12 == 0 ? 12 : time.hour % 12;
    final minute = '${time.minute}'.padLeft(2, '0');
    return num_(
      '${time.day} ${_month(time, short: true)}, $hour:$minute ${isBangla
          ? _part(time.hour)
          : time.hour < 12
          ? 'AM'
          : 'PM'}',
    );
  }

  static String _part(int hour) => hour < 4 || hour >= 20
      ? 'রাত'
      : hour < 12
      ? 'সকাল'
      : hour < 16
      ? 'দুপুর'
      : hour < 18
      ? 'বিকাল'
      : 'সন্ধ্যা';

  /// 2:05
  String clock(int ms) => num_('${ms ~/ 60000}:${'${ms ~/ 1000 % 60}'.padLeft(2, '0')}');

  String bytes(int size) => size < 1024 * 1024
      ? '${num_(size < 1024 ? 1 : (size / 1024).round())} KB'
      : '${num_((size / 1024 / 1024).toStringAsFixed(1))} MB';
}
