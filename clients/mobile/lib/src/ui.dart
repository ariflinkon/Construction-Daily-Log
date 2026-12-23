import 'package:material_ui/material_ui.dart';
import 'package:sitelog_core/sitelog_core.dart' hide Material, Notification;

import 'site.dart';

extension TextsOf on BuildContext {
  Texts get t => Site.of(this).texts;
  TextTheme get styles => Theme.of(this).textTheme;
}

Future<T?> go<T>(BuildContext context, Widget page) =>
    Navigator.of(context).push<T>(MaterialPageRoute(builder: (_) => page));

/// A page of the app. Its text stays narrow enough to read on a tablet or an unfolded phone.
class Screen extends StatelessWidget {
  const Screen({
    required this.title,
    required this.children,
    this.note,
    this.actions = const [],
    this.bottom,
    this.onRefresh,
    super.key,
  });

  final String title;
  final String? note;
  final List<Widget> actions;
  final List<Widget> children;

  /// Stays below, within reach of the thumb.
  final Widget? bottom;
  final Future<void> Function()? onRefresh;

  @override
  Widget build(BuildContext context) {
    final list = ListView(
      padding: const EdgeInsets.fromLTRB(16, 4, 16, 32),
      keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
      children: [
        for (final child in [
          if (note != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 16),
              child: Text(note!, style: context.styles.bodyMedium!.copyWith(color: context.tones.soft)),
            ),
          ...children,
        ])
          Narrow(child: child),
      ],
    );
    return Scaffold(
      appBar: AppBar(
        title: Semantics(header: true, child: Text(title)),
        actions: [...actions, const SizedBox(width: 8)],
      ),
      body: SafeArea(
        top: false,
        bottom: bottom == null,
        child: onRefresh == null ? list : RefreshIndicator(onRefresh: onRefresh!, child: list),
      ),
      bottomNavigationBar: bottom == null
          ? null
          : DecoratedBox(
              decoration: BoxDecoration(
                color: context.tones.sheet,
                border: Border(top: BorderSide(color: context.tones.line)),
              ),
              child: SafeArea(
                top: false,
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                  child: Narrow(child: bottom!),
                ),
              ),
            ),
    );
  }
}

class Narrow extends StatelessWidget {
  const Narrow({required this.child, super.key});

  final Widget child;

  @override
  Widget build(BuildContext context) => Center(
    heightFactor: 1,
    child: ConstrainedBox(
      constraints: const BoxConstraints(maxWidth: 720),
      child: SizedBox(width: double.infinity, child: child),
    ),
  );
}

class Section extends StatelessWidget {
  const Section({required this.child, this.title, this.note, this.action, super.key});

  final String? title;
  final String? note;
  final Widget? action;
  final Widget child;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 28),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (title != null)
          Row(
            children: [
              Expanded(
                child: Padding(
                  padding: const EdgeInsets.symmetric(vertical: 8),
                  child: Semantics(
                    container: true,
                    header: true,
                    child: Text(title!, style: context.styles.titleMedium),
                  ),
                ),
              ),
              ?action,
            ],
          ),
        if (note != null)
          Padding(
            padding: const EdgeInsets.only(bottom: 10),
            child: Text(note!, style: TextStyle(color: context.tones.soft)),
          ),
        // A screen reader goes through what is here piece by piece, not all of it with the title.
        Semantics(container: true, explicitChildNodes: child is Sheet, child: child),
      ],
    ),
  );
}

/// White paper with a thin edge. Several children become a list with lines between them.
class Sheet extends StatelessWidget {
  const Sheet({required this.children, this.padding = EdgeInsets.zero, super.key});

  final List<Widget> children;
  final EdgeInsets padding;

  @override
  Widget build(BuildContext context) => Material(
    color: context.tones.sheet,
    clipBehavior: Clip.antiAlias,
    shape: RoundedRectangleBorder(
      borderRadius: BorderRadius.circular(16),
      side: BorderSide(color: context.tones.line),
    ),
    child: Padding(
      padding: padding,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (n, child) in children.indexed) ...[
            if (n > 0) const Divider(),
            Semantics(container: true, child: child),
          ],
        ],
      ),
    ),
  );
}

enum Tone { plain, good, gap, stop }

extension on Tone {
  (Color, Color) of(Tones tones) => switch (this) {
    Tone.plain => (tones.ink, tones.noteWash),
    Tone.good => (tones.good, tones.goodWash),
    Tone.gap => (tones.gap, tones.gapWash),
    Tone.stop => (tones.stop, tones.stopWash),
  };
}

class Notice extends StatelessWidget {
  const Notice(this.text, {this.tone = Tone.plain, this.actions = const [], super.key});

  final String text;
  final Tone tone;
  final List<Widget> actions;

  @override
  Widget build(BuildContext context) {
    final (front, back) = tone.of(context.tones);
    return Padding(
      padding: const EdgeInsets.only(bottom: 16),
      child: Semantics(
        liveRegion: tone != Tone.plain,
        child: DecoratedBox(
          decoration: BoxDecoration(color: back, borderRadius: BorderRadius.circular(12)),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  text,
                  style: TextStyle(
                    color: tone == Tone.plain ? context.tones.ink : front,
                    fontWeight: tone == Tone.plain ? null : FontWeight.w500,
                  ),
                ),
                if (actions.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: 8),
                    child: Wrap(spacing: 8, runSpacing: 8, children: actions),
                  ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class Tag extends StatelessWidget {
  const Tag(this.text, {this.tone = Tone.plain, super.key});

  final String text;
  final Tone tone;

  @override
  Widget build(BuildContext context) {
    final (front, back) = tone.of(context.tones);
    return DecoratedBox(
      decoration: BoxDecoration(color: back, borderRadius: BorderRadius.circular(6)),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
        child: Text(text, style: context.styles.labelMedium!.copyWith(color: front)),
      ),
    );
  }
}

class Status extends StatelessWidget {
  const Status(this.status, {super.key});

  final String status;

  @override
  Widget build(BuildContext context) => Tag(
    context.t.label('status', status),
    tone: switch (status) {
      'approved' => Tone.good,
      'review' || 'pending_approval' => Tone.gap,
      _ => Tone.plain,
    },
  );
}

class Empty extends StatelessWidget {
  const Empty(this.title, {this.text, this.action, super.key});

  final String title;
  final String? text;
  final Widget? action;

  @override
  Widget build(BuildContext context) => Sheet(
    padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 32),
    children: [
      Column(
        spacing: 8,
        children: [
          Text(title, style: context.styles.titleSmall, textAlign: TextAlign.center),
          if (text != null)
            Text(
              text!,
              style: TextStyle(color: context.tones.soft),
              textAlign: TextAlign.center,
            ),
          ?action,
        ],
      ),
    ],
  );
}

class Waiting extends StatelessWidget {
  const Waiting(this.text, {super.key});

  final String text;

  @override
  Widget build(BuildContext context) => Semantics(
    liveRegion: true,
    child: Padding(
      padding: const EdgeInsets.symmetric(vertical: 20),
      child: Row(
        spacing: 14,
        children: [
          const SizedBox.square(dimension: 22, child: CircularProgressIndicator(strokeWidth: 2.5)),
          Expanded(child: Text(text)),
        ],
      ),
    ),
  );
}

/// "Name: value" lines. Nothing is shown for what nobody said.
class Facts extends StatelessWidget {
  const Facts(this.rows, {super.key});

  final List<(String, String?)> rows;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      for (final (name, value) in rows)
        if (value != null && value.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Text.rich(
              TextSpan(
                children: [
                  TextSpan(
                    text: '$name: ',
                    style: TextStyle(color: context.tones.soft),
                  ),
                  TextSpan(text: value),
                ],
              ),
            ),
          ),
    ],
  );
}

void say(BuildContext context, String text) => ScaffoldMessenger.of(context)
  ..hideCurrentSnackBar()
  ..showSnackBar(SnackBar(content: Text(text)));

/// Before something opens over a form. Otherwise the text box gets the focus back afterwards, and the keyboard covers the form.
void hideKeyboard() => FocusManager.instance.primaryFocus?.unfocus();

/// Asks before something that matters.
Future<bool> ask(
  BuildContext context, {
  required String title,
  required String yes,
  String? text,
  String? no,
  bool danger = false,
}) async =>
    await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(title),
        content: text == null ? null : SingleChildScrollView(child: Text(text)),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: Text(no ?? context.t('common.cancel'))),
          FilledButton(
            style: danger
                ? FilledButton.styleFrom(backgroundColor: context.tones.stop, foregroundColor: context.tones.sheet)
                : null,
            onPressed: () => Navigator.pop(context, true),
            child: Text(yes),
          ),
        ],
      ),
    ) ??
    false;

/// A button that waits for its work and says why it failed. For what needs the network.
class Doing extends StatefulWidget {
  const Doing({required this.label, required this.work, this.icon, this.look = Look.plain, super.key});

  final String label;
  final IconData? icon;
  final Look look;
  final Future<void> Function() work;

  @override
  State<Doing> createState() => _DoingState();
}

class _DoingState extends State<Doing> {
  bool _busy = false;

  Future<void> _go() async {
    setState(() => _busy = true);
    try {
      await widget.work();
    } on ApiError catch (error) {
      if (mounted) {
        say(context, error.text(Site.read(context).texts.locale));
      }
    } on Exception {
      if (mounted) {
        say(context, Site.read(context).texts('common.failed'));
      }
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) =>
      Press(widget.label, icon: widget.icon, look: widget.look, busy: _busy, onPressed: _busy ? null : _go);
}

enum Look { full, plain, quiet, danger }

class Press extends StatelessWidget {
  const Press(
    this.label, {
    required this.onPressed,
    this.icon,
    this.look = Look.plain,
    this.busy = false,
    this.big = false,
    super.key,
  });

  final String label;
  final IconData? icon;
  final Look look;
  final bool busy;
  final bool big;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) {
    final picture = busy
        ? SizedBox.square(
            dimension: 20,
            child: CircularProgressIndicator(strokeWidth: 2.5, color: look == Look.full ? context.tones.onTeal : null),
          )
        : icon == null
        ? null
        : Icon(icon, size: big ? 26 : 20);
    final text = Text(label, textAlign: TextAlign.center, style: big ? const TextStyle(fontSize: 18) : null);
    return switch (look) {
      Look.full => FilledButton.icon(
        onPressed: onPressed,
        icon: picture,
        label: text,
        style: big ? FilledButton.styleFrom(minimumSize: const Size(64, 64)) : null,
      ),
      Look.plain => OutlinedButton.icon(onPressed: onPressed, icon: picture, label: text),
      Look.quiet => TextButton.icon(onPressed: onPressed, icon: picture, label: text),
      Look.danger => TextButton.icon(
        onPressed: onPressed,
        icon: picture,
        label: text,
        style: TextButton.styleFrom(foregroundColor: context.tones.stop),
      ),
    };
  }
}

/// Where a share sheet points to on a tablet.
Rect? placeOf(BuildContext context) {
  final box = context.findRenderObject() as RenderBox?;
  return box == null || !box.hasSize ? null : box.localToGlobal(Offset.zero) & box.size;
}
