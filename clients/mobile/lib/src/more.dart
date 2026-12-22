import 'base.dart';
import 'capture.dart';
import 'form.dart';
import 'log.dart';
import 'projects.dart';
import 'report.dart';
import 'today.dart';
import 'update.dart';

class MoreScreen extends StatelessWidget {
  const MoreScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    final me = site.me;
    final news = me?.unreadNotificationsCount ?? 0;
    Widget row(IconData icon, String name, Widget page, {Widget? trailing}) => ListTile(
      leading: Icon(icon),
      title: Text(name),
      trailing: trailing ?? const Icon(Icons.chevron_right),
      onTap: () => go(context, page),
    );
    return Screen(
      title: t('nav.more'),
      children: [
        if (me != null)
          Section(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(me.user.name, style: context.styles.titleMedium),
                Text(
                  '${me.company.name}, ${t('role.${me.company.role}')}',
                  style: TextStyle(color: context.tones.soft),
                ),
              ],
            ),
          ),
        Section(
          child: Sheet(
            children: [
              row(
                Icons.notifications_outlined,
                t('nav.notifications'),
                const NewsScreen(),
                trailing: news == 0 ? null : Tag(t('nav.unread', {'n': news}), tone: Tone.gap),
              ),
              row(Icons.apartment, t('nav.projects'), const ProjectsScreen()),
              row(Icons.inventory_2_outlined, t('nav.materials'), const MaterialsScreen()),
              row(Icons.summarize_outlined, t('nav.summaries'), const SummariesScreen()),
              row(Icons.settings_outlined, t('nav.settings'), const SettingsScreen()),
            ],
          ),
        ),
      ],
    );
  }
}

/// Something that only the server knows. It is loaded when the page opens, and again when [of] changes.
class Loaded<T> extends StatefulWidget {
  const Loaded({required this.of, required this.load, required this.builder, super.key});

  final Object of;
  final Future<T> Function(Client client) load;
  final Widget Function(BuildContext context, T value, VoidCallback again) builder;

  @override
  State<Loaded<T>> createState() => _LoadedState<T>();
}

class _LoadedState<T> extends State<Loaded<T>> {
  T? _value;
  ApiError? _problem;
  int _asked = 0;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void didUpdateWidget(Loaded<T> old) {
    super.didUpdateWidget(old);
    if (old.of != widget.of) {
      _value = null;
      _load();
    }
  }

  Future<void> _load() async {
    final asked = ++_asked;
    _problem = null;
    T? value;
    ApiError? problem;
    try {
      value = await widget.load(Site.read(context).client);
    } on ApiError catch (error) {
      problem = error;
    }
    // Only the last question counts.
    if (mounted && asked == _asked) {
      setState(() {
        _value = value;
        _problem = problem;
      });
    }
  }

  void _again() {
    setState(() => _problem = null);
    _load();
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t, value = _value;
    if (_problem != null) {
      return Notice(
        _problem!.text(t.locale),
        tone: Tone.stop,
        actions: [Press(t('common.try_again'), onPressed: _again)],
      );
    }
    return value == null ? Waiting(t('common.loading')) : widget.builder(context, value, _again);
  }
}

class NewsScreen extends StatelessWidget {
  const NewsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    return Screen(
      title: t('nav.notifications'),
      children: [
        Loaded(
          of: 'news',
          load: (client) => client.notifications(),
          builder: (context, news, again) => news.items.isEmpty
              ? Empty(t('notifications.none'), text: t('notifications.none_note'))
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 12,
                  children: [
                    if (news.items.any((one) => one.readAt == null))
                      Align(
                        alignment: AlignmentDirectional.centerStart,
                        child: Doing(
                          label: t('notifications.read_all'),
                          work: () async {
                            await site.client.readAllNotifications();
                            again();
                            await site.engine.run();
                          },
                        ),
                      ),
                    Sheet(
                      children: [
                        for (final one in news.items)
                          ListTile(
                            title: Text(
                              t.isBangla ? one.textBn : one.textEn,
                              style: TextStyle(fontWeight: one.readAt == null ? FontWeight.w600 : null),
                            ),
                            subtitle: Text(
                              [t.time(one.createdAt), if (one.readAt == null) t('notifications.new')].join(', '),
                            ),
                            trailing: one.logId == null ? null : const Icon(Icons.chevron_right),
                            onTap: one.logId == null
                                ? null
                                : () {
                                    if (one.readAt == null) {
                                      site.client.readNotification(one.id).then((_) => site.engine.run()).ignore();
                                    }
                                    go<void>(context, LogScreen(one.logId!)).then((_) => again());
                                  },
                          ),
                      ],
                    ),
                  ],
                ),
        ),
      ],
    );
  }
}

/// What came, what was used and what should be left, from approved logs only.
class MaterialsScreen extends StatefulWidget {
  const MaterialsScreen({super.key});

  @override
  State<MaterialsScreen> createState() => _MaterialsScreenState();
}

class _MaterialsScreenState extends State<MaterialsScreen> {
  String? _project, _from, _to;

  @override
  Widget build(BuildContext context) {
    final store = Site.of(context).store, t = context.t;
    final projects = projectChoices(t, store);
    final project = _project ?? projects.firstOrNull?.$1;
    return Screen(
      title: t('nav.materials'),
      note: t('materials.note'),
      children: [
        if (project == null)
          Empty(t('today.no_projects'))
        else ...[
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 14,
            children: [
              Labelled(
                t('field.project'),
                Pick(value: project, options: projects, onChanged: (value) => setState(() => _project = value)),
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
          const SizedBox(height: 24),
          Loaded(
            of: (project, _from, _to),
            load: (client) => client.materialsLedger(project, from: _from, to: _to),
            builder: (context, ledger, _) => _Ledger(ledger),
          ),
        ],
      ],
    );
  }
}

class _Ledger extends StatelessWidget {
  const _Ledger(this.ledger);

  final Ledger ledger;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    String cell(num? value, String? unit) =>
        value == null ? t('log.not_mentioned') : [t.amount(value), if (unit != null) t.label('units', unit)].join(' ');
    final negative = ledger.materials.any((one) => (one.balance ?? 0) < 0);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: Text(
            t('materials.period', {'from': t.date(ledger.from), 'to': t.date(ledger.to), 'n': ledger.logs}),
            style: TextStyle(color: context.tones.soft),
          ),
        ),
        if (ledger.notApproved > 0) Notice(t('materials.not_approved', {'n': ledger.notApproved}), tone: Tone.gap),
        if (negative) Notice(t('materials.negative'), tone: Tone.stop),
        if (ledger.materials.isEmpty)
          Empty(t('materials.none'))
        else
          Sheet(
            children: [
              for (final one in ledger.materials)
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(one.name, style: context.styles.titleSmall),
                      Text(
                        '${t('materials.balance')}: ${one.balance == null ? t('materials.unknown') : cell(one.balance, one.unit)}',
                        style: TextStyle(
                          fontWeight: FontWeight.w600,
                          color: (one.balance ?? 0) < 0 ? context.tones.stop : null,
                        ),
                      ),
                      Facts([
                        (t('materials.received'), cell(one.received, one.unit)),
                        (t('materials.used'), cell(one.used, one.unit)),
                        (t('materials.last'), t.day(one.lastDate)),
                      ]),
                    ],
                  ),
                ),
            ],
          ),
      ],
    );
  }
}

/// The first day of the seven days or the month that ends on this day.
String firstDay(String last, String type) {
  final day = DateTime.parse('${last}T00:00:00Z');
  final DateTime first;
  if (type == 'weekly') {
    first = day.subtract(const Duration(days: 6));
  } else if (day.day == DateTime.utc(day.year, day.month + 1, 0).day) {
    first = DateTime.utc(day.year, day.month);
  } else {
    final before = DateTime.utc(day.year, day.month, 0);
    first = DateTime.utc(before.year, before.month, (day.day < before.day ? day.day : before.day) + 1);
  }
  return first.toIso8601String().substring(0, 10);
}

/// Weekly and monthly reports, added up from approved logs.
class SummariesScreen extends StatelessWidget {
  const SummariesScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, store = site.store;
    final makes =
        site.running &&
        (site.rights?.summariesCreate ?? false) &&
        (site.me?.access.summaryReports ?? false) &&
        store.projects().isNotEmpty;
    final reports = [for (final project in store.projects(all: true)) ...store.reports(project: project.id)]
      ..sort((a, b) => b.createdAt.compareTo(a.createdAt));
    return Screen(
      title: t('nav.summaries'),
      note: t('summaries.note'),
      onRefresh: site.engine.run,
      children: [
        if (makes)
          Padding(
            padding: const EdgeInsets.only(bottom: 20),
            child: Press(t('summaries.make'), icon: Icons.add, onPressed: () => go(context, const _SummaryForm())),
          ),
        Section(
          title: t('summaries.earlier'),
          child: reports.isEmpty
              ? Empty(t('summaries.none'))
              : Sheet(
                  children: [
                    for (final report in reports)
                      ListTile(
                        title: Text('${t('summaries.${report.type}')}: ${t.date(report.from)} – ${t.date(report.to)}'),
                        subtitle: Text(report.fileName),
                        trailing: const Icon(Icons.chevron_right),
                        onTap: () => go(context, SummaryScreen(report)),
                      ),
                  ],
                ),
        ),
      ],
    );
  }
}

class SummaryScreen extends StatelessWidget {
  const SummaryScreen(this.report, {super.key});

  final Report report;

  @override
  Widget build(BuildContext context) => Screen(
    title: context.t('summaries.${report.type}'),
    children: [Built(() => Site.read(context).client.report(report.id), kept: report)],
  );
}

class _SummaryForm extends StatefulWidget {
  const _SummaryForm();

  @override
  State<_SummaryForm> createState() => _SummaryFormState();
}

class _SummaryFormState extends State<_SummaryForm> {
  final _key = newId();

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    final projects = projectChoices(t, site.store);
    return FormPage(
      title: t('nav.summaries'),
      send: t('summaries.make'),
      values: {'project_id': projects.first.$1, 'type': 'weekly', 'to': dayOf(clock.now()), 'language': t.locale},
      fields: [
        Field('project_id', t('field.project'), kind: Kind.choice, options: projects),
        Field(
          'type',
          t('summaries.type'),
          kind: Kind.choice,
          options: [
            for (final type in const ['weekly', 'monthly']) (type, t('summaries.$type')),
          ],
        ),
        Field('to', t('summaries.last_day'), kind: Kind.date),
        Field(
          'language',
          t('report.language'),
          kind: Kind.choice,
          options: [
            for (final one in const ['bn', 'en']) (one, t('report.$one')),
          ],
        ),
      ],
      onSend: (values) async {
        final project = values.remove('project_id') as String;
        final report = await site.client.createSummaryReport(project, {
          ...values,
          'from': firstDay(values['to'] as String, values['type'] as String),
        }, key: _key);
        site.store.putReport(report.json);
      },
    );
  }
}

class SettingsScreen extends StatelessWidget {
  const SettingsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, store = site.store;
    final me = site.me!, usage = me.access.usage;
    final leaves = me.user.json['delete_requested_at'] as String?;
    Widget pick(String label, String value, List<(String, String)> options, ValueChanged<String> set) => Padding(
      padding: const EdgeInsets.all(16),
      child: Labelled(
        label,
        Pick(value: value, options: options, onChanged: (chosen) => chosen == null ? null : set(chosen)),
      ),
    );
    return Screen(
      title: t('nav.settings'),
      children: [
        Section(
          title: t('settings.mine'),
          child: Sheet(
            children: [
              pick(t('settings.language'), t.locale, const [('bn', 'বাংলা'), ('en', 'English')], site.setLocale),
              pick(t('settings.digits'), me.user.digits, [
                ('bn', t('digits.bn')),
                ('en', t('digits.en')),
              ], (value) => site.work.settings({'digits': value})),
              pick(t('app.theme'), site.theme, [
                for (final one in const ['system', 'light', 'dark']) (one, t('app.theme_$one')),
              ], (value) => site.theme = value),
              SwitchListTile(
                title: Text(t('app.wifi_only')),
                subtitle: Text(t('app.wifi_only_note')),
                value: store.fact('wifi_only') == '1',
                onChanged: (value) {
                  store.setFact('wifi_only', value ? '1' : null);
                  site.engine.run();
                },
              ),
            ],
          ),
        ),
        Section(
          title: t('app.usage'),
          child: Sheet(
            padding: const EdgeInsets.all(16),
            children: [
              Facts([
                for (final (name, one) in [
                  if (site.ai != 'none') ('ai_logs', usage.aiLogs),
                  if (site.hears) ('voice_minutes', usage.voiceMinutes),
                  ('storage_mb', usage.storageMb),
                  ('projects', usage.projects),
                  ('users', usage.users),
                  ('mobile_devices', usage.mobileDevices),
                ])
                  (
                    t('usage.$name'),
                    one.limit == null ? t.num_(one.used) : t('app.used_of', {'used': one.used, 'limit': one.limit!}),
                  ),
                (t('app.starts_again'), me.access.resetsAt == null ? null : t.date(me.access.resetsAt!)),
              ]),
            ],
          ),
        ),
        if (site.ai != 'none' || me.user.aiConsent)
          Section(
            title: t('settings.ai'),
            note: t(me.access.aiFree ? 'consent.free' : 'consent.what'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 8,
              children: [
                Text(
                  t(me.user.aiConsent ? 'settings.ai_given' : 'settings.ai_not_given'),
                  style: const TextStyle(fontWeight: FontWeight.w500),
                ),
                if (me.user.aiConsent)
                  Press(t('settings.ai_stop'), onPressed: () => site.work.settings({'ai_consent': false}))
                else
                  Press(
                    t('consent.agree'),
                    onPressed: () async {
                      if (await askConsent(context)) {
                        site.work.agree(free: me.access.aiFree);
                      }
                    },
                  ),
              ],
            ),
          ),
        Section(
          title: t('settings.help'),
          child: Sheet(
            children: [
              if (store.config != null)
                ListTile(
                  leading: const Icon(Icons.mail_outline),
                  title: Text(store.config!.supportEmail),
                  onTap: () => site.phone.open(Uri(scheme: 'mailto', path: store.config!.supportEmail)),
                ),
              ListTile(
                leading: const Icon(Icons.lock_outline),
                title: Text(t('account.privacy')),
                onTap: () => site.phone.open(privacyPage(site)),
              ),
              ListTile(
                leading: const Icon(Icons.info_outline),
                title: Text(t('app.version', {'version': site.info.version, 'build': site.info.build})),
                onTap: () => showLicensePage(
                  context: context,
                  applicationName: 'GeckoX Site Log',
                  applicationVersion: site.info.version,
                ),
              ),
            ],
          ),
        ),
        Section(
          child: Align(
            alignment: AlignmentDirectional.centerStart,
            child: Doing(label: t('nav.logout'), icon: Icons.logout, work: () => signOut(context)),
          ),
        ),
        Section(
          title: t('account.delete'),
          note: leaves == null ? t(me.company.role == 'owner' ? 'account.note_owner' : 'account.note') : null,
          child: Align(
            alignment: AlignmentDirectional.centerStart,
            child: leaves != null
                ? Notice(
                    t('account.on', {
                      'date': t.date(DateTime.parse(leaves).add(const Duration(days: 30)).toUtc().toIso8601String()),
                    }),
                    tone: Tone.stop,
                    actions: [
                      Doing(
                        label: t('account.keep'),
                        work: () async {
                          await site.client.cancelAccountDeletion();
                          await site.engine.run();
                        },
                      ),
                    ],
                  )
                : Doing(
                    label: t('account.delete'),
                    look: Look.danger,
                    work: () async {
                      final note = t(me.company.role == 'owner' ? 'account.note_owner' : 'account.note');
                      if (await ask(
                        context,
                        title: t('account.sure'),
                        text: note,
                        yes: t('account.yes'),
                        danger: true,
                      )) {
                        await site.client.requestAccountDeletion();
                        await site.engine.run();
                      }
                    },
                  ),
          ),
        ),
      ],
    );
  }
}

/// Warns about what is not on the server yet. After this nothing of the company is left on the phone.
Future<void> signOut(BuildContext context) async {
  final site = Site.read(context), t = site.texts;
  final left = site.store.unsent;
  final waiting = left.logs + left.open;
  final sure = await ask(
    context,
    title: t('app.sign_out_sure'),
    text: waiting == 0
        ? t('app.sign_out_text')
        : t('app.sign_out_unsent', {'n': waiting, 'voices': left.voices, 'photos': left.photos}),
    yes: t(waiting == 0 ? 'nav.logout' : 'app.sign_out_lose'),
    danger: waiting > 0,
  );
  if (!sure || await site.signOut() || !context.mounted) {
    return;
  }
  if (await ask(
    context,
    title: t('app.sign_out_offline'),
    text: t('app.sign_out_offline_text'),
    yes: t('app.sign_out_anyway'),
    danger: true,
  )) {
    await site.signOut(anyway: true);
  }
}
