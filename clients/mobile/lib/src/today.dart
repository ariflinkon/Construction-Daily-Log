import 'base.dart';
import 'capture.dart';
import 'form.dart';
import 'log.dart';
import 'more.dart';
import 'projects.dart';
import 'update.dart';
import 'works/book.dart';
import 'works/menu.dart';
import 'works/project.dart';
import 'works/today.dart';

/// GHB-007. A log that never reached the server has no number yet.
String numberOf(LogLine log) =>
    log.number == 0 ? log.project.code : '${log.project.code}-${'${log.number}'.padLeft(3, '0')}';

class TodayScreen extends StatelessWidget {
  const TodayScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, store = site.store;
    final today = dayOf(clock.now());
    final projects = store.projects();
    final logs = store.lines(day: today);
    final pending = site.approves ? store.lines(statuses: {'pending_approval'}, limit: 50) : const <Line>[];
    final open = [
      for (final log in store.lines(
        statuses: {'draft', 'processing', 'review'},
        from: dayOf(clock.now().subtract(const Duration(days: 14))),
        limit: 20,
      ))
        if (log.date != today) log,
    ];
    final mayAdd = site.rights?.projectsWrite ?? false;
    final news = site.me?.unreadNotificationsCount ?? 0;
    return Screen(
      title: t('nav.today'),
      note: t.date(today),
      actions: [
        IconButton(
          icon: Badge(
            isLabelVisible: news > 0,
            label: Text(t.num_(news)),
            child: const Icon(Icons.notifications_outlined),
          ),
          tooltip: news == 0 ? t('nav.notifications') : t('nav.unread', {'n': news}),
          onPressed: () => go(context, const NewsScreen()),
        ),
      ],
      onRefresh: () => refresh(site),
      children: [
        const AccessNotices(),
        if (site.writes && projects.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(bottom: 24),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 12,
              children: [
                Press(
                  t('today.new_log'),
                  look: Look.full,
                  big: true,
                  icon: site.hears ? Icons.mic : Icons.edit_note,
                  onPressed: () => go(context, const CaptureScreen()),
                ),
                Press(t('today.no_work'), onPressed: () => go(context, const NoWorkForm())),
              ],
            ),
          ),
        Section(title: t('app.menu_main'), child: Tiles(mainItems(site, t))),
        const Outbox(),
        const WaitingPapers(),
        const Todo(),
        if (pending.isNotEmpty) Section(title: t('today.pending', {'n': pending.length}), child: LogList(pending)),
        Section(
          title: t('today.projects'),
          child: projects.isEmpty
              ? store.fact('synced_at') == null
                    ? Waiting(t('common.loading'))
                    : Empty(
                        t('today.no_projects'),
                        text: t(mayAdd ? 'today.no_projects_owner' : 'today.no_projects_member'),
                        action: mayAdd
                            ? Press(t('projects.add'), onPressed: () => go(context, const ProjectForm()))
                            : null,
                      )
              : Sheet(
                  children: [
                    for (final project in projects)
                      _Project(project, [
                        for (final log in logs)
                          if (log.project.id == project.id) log,
                      ]),
                  ],
                ),
        ),
        if (open.isNotEmpty) Section(title: t('today.open'), note: t('today.open_note'), child: LogList(open)),
        const CheckIn(),
      ],
    );
  }
}

class _Project extends StatelessWidget {
  const _Project(this.project, this.logs);

  final Project project;
  final List<Line> logs;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final name = t.project(project.nameBn, project.nameEn);
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          InkWell(
            onTap: () => go(context, ProjectScreen(project.id)),
            child: Semantics(
              button: true,
              child: ConstrainedBox(
                constraints: const BoxConstraints(minHeight: 48),
                child: Row(
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(name, style: context.styles.titleSmall),
                          Text(project.code, style: context.styles.bodySmall),
                        ],
                      ),
                    ),
                    const Icon(Icons.chevron_right),
                  ],
                ),
              ),
            ),
          ),
          if (logs.isEmpty)
            Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Text(t('today.no_log'), style: TextStyle(color: context.tones.soft)),
                if (Site.of(context).writes)
                  Semantics(
                    label: '${t('today.start')}: $name',
                    container: true,
                    excludeSemantics: true,
                    button: true,
                    onTap: () => go(context, CaptureScreen(project: project.id)),
                    child: Press(
                      t('today.start'),
                      look: Look.quiet,
                      onPressed: () => go(context, CaptureScreen(project: project.id)),
                    ),
                  ),
              ],
            ),
          for (final log in logs)
            Semantics(
              container: true,
              button: true,
              child: InkWell(
                onTap: () => go(context, LogScreen(log.id)),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(minHeight: 48),
                  child: Row(
                    spacing: 10,
                    children: [
                      Text(
                        log.number == 0 ? t.label('shifts', log.shift) : t('log.number', {'n': log.number}),
                        style: TextStyle(color: context.tones.teal, fontWeight: FontWeight.w500),
                      ),
                      Flexible(child: Status(log.status)),
                      if (log.waiting > 0) Unsent(log),
                    ],
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// A small sign on a log that the server does not have as it is here.
class Unsent extends StatelessWidget {
  const Unsent(this.log, {super.key});

  final Line log;

  @override
  Widget build(BuildContext context) => Icon(
    log.stopped ? Icons.error_outline : Icons.cloud_upload_outlined,
    size: 22,
    color: log.stopped ? context.tones.stop : context.tones.soft,
    semanticLabel: context.t(log.stopped ? 'app.needs_you' : 'app.not_sent'),
  );
}

class LogList extends StatelessWidget {
  const LogList(this.logs, {super.key});

  final List<Line> logs;

  @override
  Widget build(BuildContext context) => Sheet(children: [for (final log in logs) _row(context, log)]);

  Widget _row(BuildContext context, Line log) {
    final t = context.t;
    final day = Text(
      [
        t.day(log.date),
        if (log.shift != 'full_day') t.label('shifts', log.shift),
        if (log.logType == 'no_work') t('log.no_work'),
      ].join(', '),
    );
    final state = Row(
      mainAxisSize: MainAxisSize.min,
      spacing: 8,
      children: [
        if (log.waiting > 0) Unsent(log),
        Flexible(child: Status(log.status)),
      ],
    );
    // Large letters need the whole width.
    final large = MediaQuery.textScalerOf(context).scale(16) > 21;
    return ListTile(
      title: Text(t.project(log.project.nameBn, log.project.nameEn)),
      subtitle: large ? Column(crossAxisAlignment: CrossAxisAlignment.start, children: [day, state]) : day,
      trailing: large ? null : ConstrainedBox(constraints: const BoxConstraints(maxWidth: 170), child: state),
      onTap: () => go(context, LogScreen(log.id)),
    );
  }
}

/// What is only on this phone: captures that are not finished, and logs that are not sent.
class Outbox extends StatelessWidget {
  const Outbox({super.key});

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, store = site.store, engine = site.engine;
    final captures = store.captures();
    final waiting = [
      for (final id in {for (final change in store.changes()) change.log}) ?_line(store, id),
    ];
    if (captures.isEmpty && waiting.isEmpty) {
      return const SizedBox.shrink();
    }
    return Section(
      title: t('outbox.title'),
      action: waiting.isEmpty || engine.sending != null
          ? null
          : Press(t('common.try_again'), look: Look.quiet, onPressed: engine.retry),
      child: Sheet(
        children: [
          for (final capture in captures) _Capture(capture),
          for (final log in waiting)
            ListTile(
              title: Text('${t.project(log.project.nameBn, log.project.nameEn)}, ${t.day(log.date)}'),
              subtitle: SendingState(log.id),
              trailing: const Icon(Icons.chevron_right),
              onTap: () => go(context, LogScreen(log.id)),
            ),
        ],
      ),
    );
  }

  static LogLine? _line(Store store, String id) {
    final log = store.log(id);
    return log == null ? null : LogLine(log.json);
  }
}

class _Capture extends StatelessWidget {
  const _Capture(this.capture);

  final Json capture;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, store = site.store;
    final id = capture['id'] as String;
    final project = store.project(capture['project'] as String);
    final media = store.media(id);
    return ListTile(
      title: Text(
        '${project == null ? '' : '${t.project(project.nameBn, project.nameEn)}, '}${t.day(capture['date'] as String)}',
      ),
      subtitle: Text(
        t('outbox.open', {
          'voices': media.where((one) => one.kind == 'voice').length,
          'photos': media.where((one) => one.kind == 'photo').length,
        }),
      ),
      trailing: IconButton(
        icon: const Icon(Icons.delete_outline),
        color: context.tones.stop,
        tooltip: t('common.delete'),
        onPressed: () async {
          if (await ask(
            context,
            title: t('outbox.delete_title'),
            text: t('outbox.delete_text'),
            yes: t('common.yes_delete'),
            no: t('common.keep'),
            danger: true,
          )) {
            for (final one in media) {
              store.removeMedia(one.id);
            }
            store.removeCapture(id);
          }
        },
      ),
      onTap: () => go(context, CaptureScreen(capture: id)),
    );
  }
}

/// Where the sending of one log is, in words, and how much is done.
class SendingState extends StatelessWidget {
  const SendingState(this.log, {super.key});

  final String log;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, engine = site.engine;
    final error = site.store.changes(log).map((change) => change.error).nonNulls.firstOrNull;
    final active = engine.sending == log;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          error != null
              ? error.text(t.locale)
              : engine.signedOut
              ? t('outbox.signed_out')
              : active
              ? t('outbox.sending')
              : engine.waitsForWifi
              ? t('app.waits_for_wifi')
              : t('outbox.waiting'),
          style: TextStyle(color: error != null ? context.tones.stop : null),
        ),
        if (active && engine.total > 0)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: LinearProgressIndicator(
              value: engine.sent / engine.total,
              borderRadius: BorderRadius.circular(4),
              minHeight: 6,
            ),
          ),
      ],
    );
  }
}

/// The project that a new log most likely is for: the one of the last log.
Project likelyProject(Store store, [String? wanted]) {
  final projects = store.projects();
  final last = wanted ?? store.lines(limit: 1).firstOrNull?.project.id;
  return projects.where((one) => one.id == last).firstOrNull ?? projects.first;
}

class NoWorkForm extends StatelessWidget {
  const NoWorkForm({super.key});

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, store = site.store, config = store.config!;
    return FormPage(
      title: t('today.no_work'),
      send: t('no_work.save'),
      above: Text(t('no_work.free'), style: TextStyle(color: context.tones.soft)),
      values: {'project_id': likelyProject(store).id, 'date': dayOf(clock.now()), 'shift': 'full_day'},
      fields: [
        Field('project_id', t('field.project'), kind: Input.choice, options: projectChoices(t, store)),
        Field('date', t('field.date'), kind: Input.date),
        Field(
          'no_work_reason',
          t('no_work.reason'),
          kind: Input.choice,
          options: choices(t, 'no_work_reasons', config.noWorkReasons),
        ),
        Field('shift', t('field.shift'), kind: Input.choice, options: choices(t, 'shifts', config.shifts)),
        Field('note', t('no_work.note'), kind: Input.area, optional: true, max: 5000),
      ],
      onSend: (values) async {
        final log = site.work.createByHand(
          store.project(values['project_id'] as String)!,
          date: values['date'] as String,
          shift: values['shift'] as String,
          noWork: values['no_work_reason'] as String,
          note: values['note'] as String?,
        );
        WidgetsBinding.instance.addPostFrameCallback((_) => context.mounted ? go(context, LogScreen(log)) : null);
      },
    );
  }
}

List<(String, String)> projectChoices(Texts t, Store store) => [
  for (final one in store.projects()) (one.id, '${t.project(one.nameBn, one.nameEn)} (${one.code})'),
];
