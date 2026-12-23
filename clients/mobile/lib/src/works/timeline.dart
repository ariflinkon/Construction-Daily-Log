import '../base.dart';
import '../form.dart';
import '../media.dart';
import '../today.dart';
import 'book.dart';
import 'files.dart';
import 'known.dart';
import 'pieces.dart';

typedef _Dated = ({Photo photo, String date});

/// All photos of a site by day, and two of them on top of each other.
class TimelineScreen extends StatefulWidget {
  const TimelineScreen({this.project, super.key});

  final String? project;

  @override
  State<TimelineScreen> createState() => _TimelineScreenState();
}

class _TimelineScreenState extends State<TimelineScreen> {
  late String? _project = widget.project;
  String? _category, _from, _to;
  List<_Dated> _picked = [];

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    final project = _project ?? (site.store.projects().isEmpty ? null : likelyProject(site.store).id);
    if (!site.works.has('timeline') || project == null) {
      return Screen(
        title: t('timeline.title'),
        children: [if (project == null) Empty(t('today.no_projects')) else const NotInPlan()],
      );
    }
    final pair = _picked.length == 2 ? ([..._picked]..sort((a, b) => a.date.compareTo(b.date))) : null;
    final page = (from: _from, to: _to, category: _category);
    return Screen(
      title: t('timeline.title'),
      note: t('timeline.note'),
      onRefresh: () => refresh(site),
      children: [
        ProjectPick(
          value: project,
          onChanged: (value) => setState(() {
            _project = value;
            _picked = [];
          }),
        ),
        const SizedBox(height: 10),
        Fold(
          title: t('app.filters'),
          child: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              Labelled(
                t('photo.category'),
                Pick(
                  value: _category,
                  none: t('works.all'),
                  options: choices(t, 'photo_categories', site.store.config?.photoCategories ?? const []),
                  onChanged: (value) => setState(() => _category = value),
                ),
              ),
              Labelled(
                t('field.from'),
                DateField(value: _from, clear: true, onChanged: (value) => setState(() => _from = value)),
              ),
              Labelled(
                t('field.to'),
                DateField(value: _to, clear: true, onChanged: (value) => setState(() => _to = value)),
              ),
            ],
          ),
        ),
        if (pair != null) _Compare(pair.first, pair.last),
        Known(
          ask: (works) => works.photos(project, from: _from, to: _to, category: _category),
          builder: (context, first) => _Days(
            key: ValueKey((project, page)),
            first: first,
            more: (cursor) => site.client.timeline(
              projectId: project,
              from: page.from,
              to: page.to,
              category: page.category,
              cursor: cursor,
            ),
            picked: {for (final one in _picked) one.photo.id},
            onPick: (one) => setState(() {
              _picked = _picked.any((other) => other.photo.id == one.photo.id)
                  ? [..._picked.where((other) => other.photo.id != one.photo.id)]
                  : [..._picked.skip(_picked.length > 1 ? 1 : 0), one];
            }),
          ),
        ),
      ],
    );
  }
}

class _Days extends StatefulWidget {
  const _Days({required this.first, required this.more, required this.picked, required this.onPick, super.key});

  final Timeline first;
  final Future<Timeline> Function(String cursor) more;
  final Set<String> picked;
  final ValueChanged<_Dated> onPick;

  @override
  State<_Days> createState() => _DaysState();
}

class _DaysState extends State<_Days> {
  final List<Json> _later = [];
  late String? _next = widget.first.nextCursor;

  @override
  void didUpdateWidget(_Days old) {
    super.didUpdateWidget(old);
    if (old.first.json != widget.first.json) {
      _later.clear();
      _next = widget.first.nextCursor;
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final days = <String, List<Photo>>{};
    for (final one in [...widget.first.items, ..._later]) {
      (days[one['date'] as String] ??= []).add(Photo(one));
    }
    if (days.isEmpty) {
      return Empty(t('timeline.none'), text: t('timeline.none_note'));
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (widget.picked.length < 2)
          Padding(
            padding: const EdgeInsets.only(bottom: 14),
            child: Text(t('timeline.pick'), style: TextStyle(color: context.tones.soft)),
          ),
        for (final MapEntry(key: day, value: photos) in days.entries)
          Section(
            title: t.date(day),
            child: Grid(least: 140, children: [for (final photo in photos) _tile(context, (photo: photo, date: day))]),
          ),
        if (_next != null)
          Doing(
            label: t('works.more'),
            work: () async {
              final page = await widget.more(_next!);
              if (mounted) {
                setState(() {
                  _later.addAll(page.items);
                  _next = page.nextCursor;
                });
              }
            },
          ),
      ],
    );
  }

  Widget _tile(BuildContext context, _Dated one) {
    final t = context.t, on = widget.picked.contains(one.photo.id);
    final words = captionOf(t, one.photo) ?? t('timeline.no_caption');
    return Semantics(
      button: true,
      selected: on,
      label: words,
      onTap: () => widget.onPick(one),
      excludeSemantics: true,
      child: Material(
        color: context.tones.sheet,
        clipBehavior: Clip.antiAlias,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(14),
          side: BorderSide(color: on ? context.tones.teal : context.tones.line, width: on ? 3 : 1),
        ),
        child: InkWell(
          onTap: () => widget.onPick(one),
          onLongPress: () async {
            final file = await Kept.photo(Site.read(context), one.photo);
            if (context.mounted) {
              await go(context, LargePicture(file, words));
            }
          },
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              AspectRatio(aspectRatio: 4 / 3, child: Picture(one.photo, thumb: true)),
              Padding(
                padding: const EdgeInsets.all(10),
                child: Text(words, maxLines: 3, overflow: TextOverflow.ellipsis, style: context.styles.bodySmall),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Before and after, with a line that is pushed between them.
class _Compare extends StatefulWidget {
  const _Compare(this.before, this.after);

  final _Dated before;
  final _Dated after;

  @override
  State<_Compare> createState() => _CompareState();
}

class _CompareState extends State<_Compare> {
  double _part = 0.5;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    Widget name(String date, AlignmentGeometry place) => Align(
      alignment: place,
      child: Container(
        margin: const EdgeInsets.all(8),
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 2),
        decoration: BoxDecoration(color: const Color(0xcc000000), borderRadius: BorderRadius.circular(20)),
        child: Text(t.date(date), style: context.styles.bodySmall!.copyWith(color: Colors.white)),
      ),
    );
    Widget picture(_Dated one, String key) => SizedBox.expand(
      key: ValueKey(one.photo.id),
      child: FittedBox(
        fit: BoxFit.cover,
        clipBehavior: Clip.hardEdge,
        child: SizedBox(
          width: one.photo.width.toDouble(),
          height: one.photo.height.toDouble(),
          child: Picture(one.photo, label: t(key, {'date': t.date(one.date)})),
        ),
      ),
    );
    return Section(
      title: t('timeline.compare'),
      child: Column(
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(14),
            child: AspectRatio(
              aspectRatio: 4 / 3,
              child: LayoutBuilder(
                builder: (context, box) => GestureDetector(
                  onHorizontalDragUpdate: (touch) =>
                      setState(() => _part = (touch.localPosition.dx / box.maxWidth).clamp(0, 1)),
                  child: Stack(
                    fit: StackFit.expand,
                    children: [
                      picture(widget.after, 'timeline.after'),
                      ClipRect(clipper: _Left(_part), child: picture(widget.before, 'timeline.before')),
                      Positioned(
                        left: box.maxWidth * _part - 1,
                        top: 0,
                        bottom: 0,
                        child: const ColoredBox(color: Colors.white, child: SizedBox(width: 2)),
                      ),
                      name(widget.before.date, AlignmentDirectional.bottomStart),
                      name(widget.after.date, AlignmentDirectional.bottomEnd),
                    ],
                  ),
                ),
              ),
            ),
          ),
          Semantics(
            label: t('timeline.slide'),
            child: Slider(value: _part, onChanged: (value) => setState(() => _part = value)),
          ),
        ],
      ),
    );
  }
}

class _Left extends CustomClipper<Rect> {
  const _Left(this.part);

  final double part;

  @override
  Rect getClip(Size size) => Rect.fromLTWH(0, 0, size.width * part, size.height);

  @override
  bool shouldReclip(_Left old) => old.part != part;
}
