import 'package:flutter/semantics.dart';
import 'package:flutter/services.dart';

import 'base.dart';

enum Input { text, area, number, date, choice, check }

class Field {
  const Field(
    this.name,
    this.label, {
    this.kind = Input.text,
    this.optional = false,
    this.max = 200,
    this.options = const [],
    this.suggestions = const [],
    this.hint,
    this.when,
    this.find,
    this.onFind,
  });

  final String name;
  final String label;
  final Input kind;
  final bool optional;
  final int max;

  /// Value and words.
  final List<(String, String)> options;
  final List<String> suggestions;
  final String? hint;
  final bool Function(Json values)? when;

  /// A button below that fills the box in, such as with the place of the phone.
  final String? find;
  final Future<String?> Function()? onFind;
}

/// A form on a page of its own. It closes when [onSend] worked, and asks before it throws typed text away.
class FormPage extends StatefulWidget {
  const FormPage({
    required this.title,
    required this.fields,
    required this.onSend,
    this.values = const {},
    this.send,
    this.above,
    this.below,
    super.key,
  });

  final String title;
  final List<Field> fields;
  final Json values;
  final String? send;
  final Widget? above;

  /// What else can be done with it, such as deleting. It gets a way to close the page.
  final Widget Function(BuildContext context, VoidCallback close)? below;

  /// An ApiError is shown above the button.
  final Future<void> Function(Json values) onSend;

  @override
  State<FormPage> createState() => _FormPageState();
}

class _FormPageState extends State<FormPage> {
  final _form = GlobalKey<FormState>();
  final Map<String, TextEditingController> _typed = {};
  late final Json _values = {for (final field in widget.fields) field.name: widget.values[field.name]};
  bool _changed = false, _busy = false, _tried = false;
  String? _problem;

  Texts get _t => Site.read(context).texts;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    for (final field in widget.fields) {
      if (const {Input.text, Input.area, Input.number}.contains(field.kind)) {
        final value = _values[field.name];
        _typed.putIfAbsent(
          field.name,
          () => TextEditingController(
            text: value == null
                ? ''
                : field.kind == Input.number
                ? _t.num_(value is double && value == value.truncate() ? value.toInt() : value as Object)
                : '$value',
          ),
        );
      }
    }
  }

  @override
  void dispose() {
    for (final one in _typed.values) {
      one.dispose();
    }
    super.dispose();
  }

  String? _wrong(Field field) {
    final text = _typed[field.name]?.text.trim();
    if (field.kind == Input.number && !readNumber(text!).good) {
      return _t('form.number');
    }
    final empty = text != null ? text.isEmpty : field.kind != Input.check && _values[field.name] == null;
    return empty && !field.optional ? _t('form.required') : null;
  }

  Future<void> _send() async {
    setState(() {
      _tried = true;
      _problem = null;
    });
    if (!_form.currentState!.validate()) {
      return;
    }
    final values = <String, dynamic>{};
    for (final field in widget.fields.where((field) => field.when?.call(_values) ?? true)) {
      final text = _typed[field.name]?.text.trim();
      values[field.name] = switch (field.kind) {
        Input.number => readNumber(text!).value,
        Input.text || Input.area => text!.isEmpty ? null : text,
        _ => _values[field.name],
      };
    }
    setState(() => _busy = true);
    try {
      await widget.onSend(values);
      if (mounted) {
        _changed = false;
        Navigator.pop(context);
      }
    } on ApiError catch (error) {
      if (mounted) {
        setState(() => _problem = error.text(_t.locale));
      }
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  void _set(String name, Object? value) => setState(() {
    _values[name] = value;
    _changed = true;
  });

  void _close() {
    setState(() => _changed = false);
    Navigator.pop(context);
  }

  @override
  Widget build(BuildContext context) => PopScope(
    canPop: !_changed && !_busy,
    onPopInvokedWithResult: (popped, _) async {
      if (!popped &&
          !_busy &&
          await ask(
            context,
            title: context.t('app.discard'),
            yes: context.t('app.discard_yes'),
            no: context.t('common.keep'),
          ) &&
          mounted) {
        _close();
      }
    },
    child: Screen(
      title: widget.title,
      bottom: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (_problem != null) Notice(_problem!, tone: Tone.stop),
          Press(widget.send ?? context.t('common.save'), look: Look.full, busy: _busy, onPressed: _busy ? null : _send),
        ],
      ),
      children: [
        Form(
          key: _form,
          autovalidateMode: _tried ? AutovalidateMode.onUserInteraction : AutovalidateMode.disabled,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 18,
            children: [
              ?widget.above,
              for (final field in widget.fields)
                if (field.when?.call(_values) ?? true) _field(context, field),
              if (widget.below != null) widget.below!(context, _close),
            ],
          ),
        ),
      ],
    ),
  );

  Widget _field(BuildContext context, Field field) {
    final label = field.optional && field.kind != Input.check
        ? '${field.label} (${context.t('common.optional')})'
        : field.label;
    final look = InputDecoration(helperText: field.hint, helperMaxLines: 6);
    if (field.kind == Input.check) {
      return CheckboxListTile(
        contentPadding: EdgeInsets.zero,
        controlAffinity: ListTileControlAffinity.leading,
        title: Text(field.label, style: context.styles.bodyLarge),
        value: _values[field.name] == true,
        onChanged: (value) => _set(field.name, value),
      );
    }
    final Widget input;
    var below = const <Widget>[];
    switch (field.kind) {
      case Input.choice:
        input = Pick(
          key: ValueKey(field.name),
          value: _values[field.name] as String?,
          none: field.optional ? '–' : null,
          options: field.options,
          decoration: look,
          validator: (_) => _wrong(field),
          onChanged: (value) => _set(field.name, value),
        );
      case Input.date:
        input = DateField(
          value: _values[field.name] as String?,
          onChanged: (value) => _set(field.name, value),
          validator: (_) => _wrong(field),
          clear: field.optional,
        );
      default:
        final number = field.kind == Input.number;
        input = TextFormField(
          key: ValueKey(field.name),
          controller: _typed[field.name],
          decoration: look,
          keyboardType: number
              ? const TextInputType.numberWithOptions(decimal: true)
              : field.kind == Input.area
              ? TextInputType.multiline
              : null,
          textCapitalization: TextCapitalization.sentences,
          minLines: field.kind == Input.area ? 3 : 1,
          maxLines: field.kind == Input.area ? 8 : 1,
          inputFormatters: number ? null : [LengthLimitingTextInputFormatter(field.max)],
          validator: (_) => _wrong(field),
          onChanged: (_) => _changed ? null : setState(() => _changed = true),
        );
        below = [
          if (field.onFind != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Doing(
                label: field.find!,
                icon: Icons.my_location,
                look: Look.quiet,
                work: () async {
                  final found = await field.onFind!();
                  if (!mounted) {
                    return;
                  }
                  if (found == null) {
                    say(this.context, _t('app.place_failed'));
                  } else {
                    _typed[field.name]!.text = found;
                    setState(() => _changed = true);
                  }
                },
              ),
            ),
          if (field.suggestions.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  for (final words in field.suggestions)
                    ActionChip(
                      label: Text(words),
                      materialTapTargetSize: MaterialTapTargetSize.padded,
                      onPressed: () {
                        _typed[field.name]!.text = words;
                        setState(() => _changed = true);
                      },
                    ),
                ],
              ),
            ),
        ];
    }
    return Labelled(label, input, below: below);
  }
}

/// One of a list. Long names have more lines in the list, and one in the box.
class Pick extends StatefulWidget {
  const Pick({
    required this.value,
    required this.options,
    required this.onChanged,
    this.none,
    this.decoration = const InputDecoration(),
    this.validator,
    super.key,
  });

  final String? value;

  /// Value and words.
  final List<(String, String)> options;

  /// The words for no choice, where that is allowed.
  final String? none;
  final ValueChanged<String?> onChanged;
  final InputDecoration decoration;
  final String? Function(String?)? validator;

  @override
  State<Pick> createState() => _PickState();
}

class _PickState extends State<Pick> {
  /// Outlives the box, which is made anew with each choice. Without it the text box before gets the focus back, and the
  /// keyboard comes up over the form.
  final _focus = FocusNode();

  @override
  void dispose() {
    _focus.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final Pick(:value, :options, :none, :onChanged, :decoration, :validator) = widget;
    final all = [if (none != null) (null, none), ...options];
    return DropdownButtonFormField<String?>(
      key: ValueKey(value),
      focusNode: _focus,
      initialValue: value,
      isExpanded: true,
      itemHeight: null,
      style: context.styles.bodyLarge,
      decoration: decoration,
      validator: validator,
      onChanged: onChanged,
      selectedItemBuilder: (_) => [
        for (final (_, words) in all) Text(words, maxLines: 1, overflow: TextOverflow.ellipsis),
      ],
      items: [
        for (final (id, words) in all)
          DropdownMenuItem(
            value: id,
            child: Padding(padding: const EdgeInsets.symmetric(vertical: 8), child: Text(words)),
          ),
      ],
    );
  }
}

/// A few choices beside each other.
class Segments<T extends Object> extends StatelessWidget {
  const Segments({required this.value, required this.options, required this.onChanged, super.key});

  final T value;
  final List<(T, String)> options;
  final ValueChanged<T> onChanged;

  @override
  Widget build(BuildContext context) => SegmentedButton<T>(
    showSelectedIcon: false,
    style: SegmentedButton.styleFrom(
      selectedBackgroundColor: context.tones.noteWash,
      minimumSize: const Size(48, 48),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
    ),
    segments: [
      for (final (id, words) in options)
        ButtonSegment(
          value: id,
          label: Text(words, textAlign: TextAlign.center),
        ),
    ],
    selected: {value},
    onSelectionChanged: (chosen) => onChanged(chosen.first),
  );
}

/// The name stands above its box, where it stays readable while somebody types.
class Labelled extends StatelessWidget {
  const Labelled(this.label, this.child, {this.below = const [], super.key}) : _one = true;

  /// Several buttons under one name. A screen reader goes to each of them.
  const Labelled.group(this.label, this.child, {super.key}) : below = const [], _one = false;

  final String label;
  final Widget child;

  /// Buttons that help to fill the box. They stay apart from it, or a screen reader would not find them.
  final List<Widget> below;
  final bool _one;

  @override
  Widget build(BuildContext context) {
    final box = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        Text(label, style: context.styles.labelLarge),
        child,
      ],
    );
    final named = _one ? MergeSemantics(child: box) : box;
    return below.isEmpty ? named : Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [named, ...below]);
  }
}

class DateField extends StatelessWidget {
  const DateField({
    required this.value,
    required this.onChanged,
    this.validator,
    this.clear = false,
    this.month = false,
    this.wrong,
    super.key,
  });

  final String? value;
  final ValueChanged<String?> onChanged;
  final String? Function(String?)? validator;
  final bool clear;

  /// Only the month counts.
  final bool month;
  final String? wrong;

  @override
  Widget build(BuildContext context) => FormField<String>(
    validator: validator,
    builder: (state) => InkWell(
      borderRadius: BorderRadius.circular(10),
      onTap: () async {
        hideKeyboard();
        final now = clock.now().toUtc().add(dhaka);
        final picked = await showDatePicker(
          context: context,
          initialDate: value == null ? DateTime(now.year, now.month, now.day) : DateTime.parse(value!),
          firstDate: DateTime(2000),
          lastDate: DateTime(now.year + 20),
        );
        if (picked != null) {
          onChanged(picked.toIso8601String().substring(0, 10));
        }
      },
      child: Semantics(
        button: true,
        // The cross is part of the box, so a screen reader offers it as an action of the box.
        customSemanticsActions: {
          if (clear && value != null) CustomSemanticsAction(label: context.t('common.delete')): () => onChanged(null),
        },
        child: InputDecorator(
          decoration: InputDecoration(
            errorText: wrong ?? state.errorText,
            suffixIcon: clear && value != null
                ? ExcludeSemantics(
                    child: IconButton(
                      icon: const Icon(Icons.close),
                      tooltip: context.t('common.delete'),
                      onPressed: () => onChanged(null),
                    ),
                  )
                : const Icon(Icons.calendar_today_outlined, size: 20),
          ),
          child: Text(
            value == null
                ? context.t('common.choose')
                : month
                ? context.t.month(value!)
                : context.t.date(value!),
          ),
        ),
      ),
    ),
  );
}

List<(String, String)> choices(Texts t, String group, List<String> values) => [
  for (final value in values) (value, t.label(group, value)),
];
