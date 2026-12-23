import '../base.dart';

/// Shows the last answer at once and asks the server behind it. Without a network the last answer stays, with its time.
class Known<T> extends StatefulWidget {
  const Known({
    required this.ask,
    required this.builder,
    this.waiting,
    this.quiet = false,
    this.whole = false,
    this.page,
    super.key,
  });

  final Ask<T> Function(Works works) ask;
  final Widget Function(BuildContext context, T value) builder;

  /// Instead of the usual words while nothing is known.
  final Widget? waiting;

  /// For what is only nice to have: [waiting] also stays when it cannot be loaded.
  final bool quiet;

  /// [builder] gives a whole [Screen], and its parts say for themselves how old they are.
  final bool whole;

  /// The screen around all of it, the waiting too.
  final Widget Function(BuildContext context, T? value, Widget body)? page;

  @override
  State<Known<T>> createState() => _KnownState<T>();
}

class _KnownState<T> extends State<Known<T>> {
  String? _name, _at;
  T? _value;
  ApiError? _problem;
  int _asked = 0;
  bool _stale = false;
  ValueNotifier<int>? _round;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final round = Site.of(context).store.round;
    if (round != _round) {
      _round?.removeListener(_changed);
      _round = round..addListener(_changed);
    }
    _look();
  }

  @override
  void didUpdateWidget(Known<T> old) {
    super.didUpdateWidget(old);
    _look();
  }

  @override
  void dispose() {
    _round?.removeListener(_changed);
    super.dispose();
  }

  void _changed() {
    _stale = true;
    final works = Site.read(context).works, kept = works.kept(widget.ask(works));
    if (kept != null) {
      setState(() => _value = kept.$1);
    }
    if (mounted && (ModalRoute.of(context)?.isCurrent ?? true)) {
      _load();
    }
  }

  void _look() {
    final works = Site.read(context).works, ask = widget.ask(works);
    if (ask.name != _name) {
      _name = ask.name;
      final kept = works.kept(ask);
      _value = kept?.$1;
      _at = kept?.$2;
      _load();
    } else if (_stale && (ModalRoute.isCurrentOf(context) ?? true)) {
      _load();
    }
  }

  Future<void> _load() async {
    final asked = ++_asked;
    _stale = false;
    final works = Site.read(context).works;
    T? value;
    ApiError? problem;
    try {
      value = await works.fresh(widget.ask(works));
    } on ApiError catch (error) {
      problem = error;
    }
    if (mounted && asked == _asked) {
      setState(() {
        _problem = problem;
        if (problem == null) {
          _value = value;
          _at = null;
        } else if (!problem.passing) {
          // The right was taken away, or it is gone. The copy goes too.
          _value = null;
        }
      });
    }
  }

  void _again() {
    setState(() => _problem = null);
    _load();
  }

  @override
  Widget build(BuildContext context) {
    final value = _value;
    if (widget.whole) {
      return value == null ? Screen(title: '', children: [_body(context)]) : widget.builder(context, value);
    }
    return widget.page?.call(context, value, _body(context)) ?? _body(context);
  }

  Widget _body(BuildContext context) {
    final t = context.t, value = _value, problem = _problem;
    if (value == null) {
      return problem == null || widget.quiet
          ? widget.waiting ?? Waiting(t('common.loading'))
          : Notice(
              problem.text(t.locale),
              tone: Tone.stop,
              actions: [Press(t('common.try_again'), onPressed: _again)],
            );
    }
    final page = widget.builder(context, value);
    return problem == null || _at == null || widget.quiet
        ? page
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Notice(
                t('app.old_copy', {'time': t.time(_at!)}),
                tone: Tone.gap,
                actions: [Press(t('common.try_again'), look: Look.quiet, onPressed: _again)],
              ),
              page,
            ],
          );
  }
}

/// The kinds of record by name.
class WithKinds extends StatelessWidget {
  const WithKinds({required this.builder, this.waiting, this.whole = false, super.key});

  final Widget Function(BuildContext context, Map<String, Kind> kinds) builder;
  final Widget? waiting;
  final bool whole;

  @override
  Widget build(BuildContext context) => Known(
    ask: (works) => works.kinds(),
    waiting: waiting,
    whole: whole,
    builder: (context, kinds) => builder(context, {for (final one in kinds.kinds) one.name: one}),
  );
}
