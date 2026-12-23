import '../base.dart';
import '../form.dart';
import '../place.dart';
import '../today.dart';
import 'figure.dart';
import 'known.dart';
import 'links.dart';
import 'record_form.dart';

/// What waits for this person today. Without a network it shows what was known the last time.
class Todo extends StatelessWidget {
  const Todo({super.key});

  static const _most = 5;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    if (!Site.of(context).works.has('dashboard')) {
      return const SizedBox.shrink();
    }
    return Known(
      quiet: true,
      waiting: const SizedBox.shrink(),
      ask: (works) => works.figure('todo'),
      builder: (context, figure) {
        final rows = figure.tables.firstOrNull?.rows ?? const <Json>[];
        return rows.isEmpty
            ? const SizedBox.shrink()
            : Section(
                title: t('todo.title', {'n': rows.length}),
                action: rows.length > _most
                    ? Press(t('todo.all'), look: Look.quiet, onPressed: () => go(context, const FigureScreen('todo')))
                    : null,
                child: Sheet(
                  children: [
                    for (final row in rows.take(_most))
                      MergeSemantics(
                        child: InkWell(
                          onTap: row['href'] == null ? null : () => follow(context, row['href'] as String),
                          child: Padding(
                            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              spacing: 4,
                              children: [
                                Tag('${row['what']}', tone: row['tone'] == 'bad' ? Tone.stop : Tone.plain),
                                Text('${row['about']}'),
                                if (row['project'] != null || row['date'] != null)
                                  Text(
                                    [?row['project'], if (row['date'] != null) t.day('${row['date']}')].join(' · '),
                                    style: context.styles.bodySmall,
                                  ),
                              ],
                            ),
                          ),
                        ),
                      ),
                  ],
                ),
              );
      },
    );
  }
}

/// A member of the staff arrives and leaves.
class CheckIn extends StatefulWidget {
  const CheckIn({super.key});

  @override
  State<CheckIn> createState() => _CheckInState();
}

class _CheckInState extends State<CheckIn> {
  String? _project;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, projects = site.store.projects();
    if (!site.works.has('checkin') || !site.running || site.tooOld || projects.isEmpty) {
      return const SizedBox.shrink();
    }
    final day = dayOf(clock.now());
    return Known(
      quiet: true,
      waiting: const SizedBox.shrink(),
      ask: (works) => works.records(Filter('checkin', from: day, to: day)),
      builder: (context, page) {
        final mine = [
          for (final one in page.items)
            if (one.data['person'] == site.me?.user.id) one,
        ];
        final open = mine.where((one) => one.data['out_at'] == null).firstOrNull;
        final left = [
          for (final one in projects)
            if (!mine.any((record) => record.project?.id == one.id)) one,
        ];
        final project = left.where((one) => one.id == _project).firstOrNull ?? left.firstOrNull;
        return Section(
          title: t('checkin.title'),
          note: t('checkin.note'),
          child: Sheet(
            padding: const EdgeInsets.all(16),
            children: [
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 12,
                children: [
                  for (final one in mine)
                    Text(
                      [
                        '${one.project?.name}: ${t('checkin.came', {'time': t.num_('${one.data['in_at']}')})}',
                        if (one.data['out_at'] != null) t('checkin.left', {'time': t.num_('${one.data['out_at']}')}),
                        if (one.data['distance'] case final num far) t('checkin.distance', {'n': far}),
                      ].join(', '),
                    ),
                  if (open == null && left.length > 1)
                    Pick(
                      value: project?.id,
                      options: [
                        for (final one in projectChoices(t, site.store))
                          if (left.any((p) => p.id == one.$1)) one,
                      ],
                      onChanged: (value) => setState(() => _project = value),
                    ),
                  if (open != null || project != null)
                    Doing(
                      label: t(open == null ? 'checkin.arrive' : 'checkin.leave'),
                      icon: Icons.location_on_outlined,
                      look: open == null ? Look.full : Look.plain,
                      work: () => _send(open, project?.id),
                    ),
                ],
              ),
            ],
          ),
        );
      },
    );
  }

  Future<void> _send(RecordLine? open, String? project) async {
    final site = Site.read(context), t = site.texts;
    final place = await askPlace(context);
    final data = {
      if (place != null) ...{'latitude': place.latitude, 'longitude': place.longitude, 'accuracy': place.accuracy},
    };
    await site.works.put(
      (client) => open == null
          ? client.createRecord({'kind': 'checkin', 'project_id': project, 'data': data}, key: newId())
          : client.updateRecord(open.id, {'data': data, 'lock_version': open.lockVersion}),
    );
    if (mounted) {
      say(context, t('common.saved'));
    }
  }
}

/// Entries that are only on this phone, with what the server said about them.
class WaitingPapers extends StatelessWidget {
  const WaitingPapers({super.key});

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, papers = site.store.papers();
    return papers.isEmpty
        ? const SizedBox.shrink()
        : Section(
            title: t('app.papers_wait'),
            action: papers.any((one) => one.error != null)
                ? Press(t('common.try_again'), look: Look.quiet, onPressed: site.engine.retry)
                : null,
            child: Sheet(
              children: [
                for (final one in papers)
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 10, 8, 10),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(one.title, style: context.styles.titleSmall),
                        Text(
                          one.error?.text(t.locale) ?? t('app.paper_waits'),
                          style: TextStyle(color: one.error == null ? context.tones.soft : context.tones.stop),
                        ),
                        Wrap(
                          children: [
                            if (one.error != null && one.record == null)
                              Press(
                                t('app.paper_fix'),
                                look: Look.quiet,
                                onPressed: () => add(context, RecordFormScreen(one.body['kind'] as String, paper: one)),
                              ),
                            Press(
                              t('common.delete'),
                              look: Look.danger,
                              onPressed: () async {
                                if (await ask(
                                  context,
                                  title: t('app.paper_drop'),
                                  yes: t('common.yes_delete'),
                                  danger: true,
                                )) {
                                  site.store.dropPaper(one.id);
                                }
                              },
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
              ],
            ),
          );
  }
}
