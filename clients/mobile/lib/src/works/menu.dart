import '../base.dart';
import '../history.dart';
import '../more.dart';
import '../projects.dart';
import 'attendance.dart';
import 'book.dart';
import 'boq.dart';
import 'calculator.dart';
import 'figure.dart';
import 'known.dart';
import 'links.dart';
import 'pieces.dart';
import 'record_form.dart';
import 'schedule.dart';
import 'timeline.dart';

/// The subjects of the server, in the order of the website.
enum Area {
  money(Icons.payments_outlined),
  people(Icons.groups_outlined),
  store(Icons.warehouse_outlined),
  sub(Icons.handshake_outlined),
  contract(Icons.request_quote_outlined),
  schedule(Icons.calendar_month_outlined),
  quality(Icons.verified_outlined),
  papers(Icons.architecture_outlined),
  client(Icons.real_estate_agent_outlined);

  const Area(this.icon);

  final IconData icon;

  String title(Texts t) => t('app.menu_$name');

  /// Known from the sign-in on, so the menu does not wait for the network.
  bool open(Site site) {
    final rights = site.rights;
    return switch (this) {
      // Everybody who may see anything can write down what they spent.
      money || papers || quality || schedule || sub => rights?.read ?? false,
      people => (rights?.peopleWrite ?? false) || (rights?.moneySee ?? false) || (rights?.projectsWrite ?? false),
      store => (rights?.storeSee ?? false) || (rights?.read ?? false),
      contract => (rights?.siteWrite ?? false) || (rights?.planWrite ?? false) || (rights?.moneySee ?? false),
      client => (rights?.planWrite ?? false) || (rights?.moneySee ?? false),
    };
  }
}

/// A way to a page, for the tiles, the lists and the search.
class MenuItem {
  const MenuItem(this.icon, this.name, this.page, {this.open = true, this.onAdd});

  final IconData icon;
  final String name;
  final Widget Function() page;

  /// Is it in the package?
  final bool open;
  final Future<void> Function(BuildContext context)? onAdd;
}

/// Quick work of a subject, before its books.
List<MenuItem> toolsOf(Site site, Texts t, Area area, {String? project}) => [
  if (area == Area.people && (site.rights?.peopleWrite ?? false))
    MenuItem(
      Icons.how_to_reg_outlined,
      t('attendance.title'),
      () => AttendanceScreen(project: project),
      open: site.works.has('attendance'),
    ),
  if (area == Area.store) ...[
    MenuItem(Icons.inventory_2_outlined, t('nav.materials'), () => const MaterialsScreen()),
    MenuItem(
      Icons.calculate_outlined,
      t('calculator.title'),
      () => const CalculatorScreen(),
      open: site.works.has('calculator'),
    ),
  ],
  if (area == Area.contract && (site.rights?.planWrite ?? false))
    MenuItem(Icons.upload_file, t('boq.title'), () => BoqScreen(project: project), open: site.works.has('boq')),
  if (area == Area.schedule)
    MenuItem(Icons.calendar_month_outlined, t('schedule.title'), () => ScheduleScreen(project: project)),
  if (area == Area.schedule || area == Area.papers)
    MenuItem(
      Icons.photo_library_outlined,
      t('timeline.title'),
      () => TimelineScreen(project: project),
      open: site.works.has('timeline'),
    ),
];

List<MenuItem> booksOf(Site site, Texts t, String area, Iterable<Kind> kinds, {String? project}) => [
  for (final kind in kinds)
    if (kind.area == area && kind.see && (project == null || kind.scope != 'company'))
      MenuItem(
        Icons.menu_book_outlined,
        kind.many,
        () => BookScreen(kind.name, project: project),
        open: site.works.has(kind.name),
        onAdd: site.adds(kind)
            ? (context) => switch (kind.name) {
                'attendance' => go<void>(context, AttendanceScreen(project: project)),
                'letter' => go<void>(context, LetterScreen(project: project)),
                _ => add(context, RecordFormScreen(kind.name, project: project)),
              }
            : null,
      ),
];

List<MenuItem> figuresOf(String area, Iterable<FiguresFiguresItem> figures, {String? project}) => [
  for (final one in figures)
    if (one.group == area && !const {'overview', 'project'}.contains(one.name))
      MenuItem(Icons.bar_chart, one.title, () => FigureScreen(one.name, project: project), open: one.open),
];

/// The tiles in front, the same on the first page and on the page of all menus.
List<MenuItem> mainItems(Site site, Texts t) => [
  MenuItem(Icons.apartment, t('nav.projects'), () => const ProjectsScreen()),
  for (final area in Area.values)
    if (area.open(site)) MenuItem(area.icon, area.title(t), () => AreaScreen(area)),
  MenuItem(Icons.summarize_outlined, t('app.menu_reports'), () => const SummariesScreen()),
  MenuItem(Icons.history, t('nav.history'), () => const HistoryScreen()),
];

class Tiles extends StatelessWidget {
  const Tiles(this.items, {super.key});

  final List<MenuItem> items;

  @override
  Widget build(BuildContext context) => Grid(
    least: 92,
    gap: 10,
    children: [
      for (final item in items)
        MergeSemantics(
          child: Material(
            color: context.tones.sheet,
            clipBehavior: Clip.antiAlias,
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(16),
              side: BorderSide(color: context.tones.line),
            ),
            child: Semantics(
              button: true,
              child: InkWell(
                onTap: () => go(context, item.page()),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(minHeight: 88),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 12),
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      spacing: 6,
                      children: [
                        Icon(item.icon, size: 28, color: context.tones.teal),
                        Text(
                          item.name,
                          textAlign: TextAlign.center,
                          style: context.styles.labelLarge!.copyWith(fontSize: 14, height: 1.3),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
        ),
    ],
  );
}

/// The subjects of one project.
class AreaTiles extends StatelessWidget {
  const AreaTiles({required this.project, super.key});

  final String project;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    return Tiles([
      for (final area in Area.values)
        if (area.open(site)) MenuItem(area.icon, area.title(t), () => AreaScreen(area, project: project)),
    ]);
  }
}

class ItemList extends StatelessWidget {
  const ItemList(this.items, {super.key});

  final List<MenuItem> items;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    return Sheet(
      children: [
        for (final item in items)
          ListTile(
            leading: Icon(item.open ? item.icon : Icons.lock_outline),
            title: Text(item.name),
            subtitle: item.open ? null : Text(t('works.not_in_plan')),
            trailing: item.onAdd == null
                ? const Icon(Icons.chevron_right)
                : IconButton(
                    icon: const Icon(Icons.add_circle_outline),
                    color: context.tones.teal,
                    tooltip: '${t('works.add_new')}: ${item.name}',
                    onPressed: () => item.onAdd!(context),
                  ),
            onTap: () => go(context, item.page()),
          ),
      ],
    );
  }
}

/// One subject: its tools, its books and its reports.
class AreaScreen extends StatelessWidget {
  const AreaScreen(this.area, {this.project, super.key});

  final Area area;
  final String? project;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    final tools = toolsOf(site, t, area, project: project);
    final here = project == null ? null : site.store.project(project!);
    return Screen(
      title: area.title(t),
      note: here == null ? null : t.project(here.nameBn, here.nameEn),
      onRefresh: () => refresh(site),
      children: [
        if (tools.isNotEmpty) Section(title: t('app.menu_tools'), child: ItemList(tools)),
        WithKinds(
          builder: (context, kinds) {
            final books = booksOf(site, t, area.name, kinds.values, project: project);
            return books.isEmpty
                ? const SizedBox.shrink()
                : Section(title: t('app.menu_books'), child: ItemList(books));
          },
        ),
        Known(
          waiting: const SizedBox.shrink(),
          ask: (works) => works.figures(),
          builder: (context, all) {
            final figures = figuresOf(area.name, all.figures, project: project);
            return figures.isEmpty
                ? const SizedBox.shrink()
                : Section(title: t('app.menu_figures'), child: ItemList(figures));
          },
        ),
      ],
    );
  }
}

/// The whole company at a glance.
class DashboardScreen extends StatelessWidget {
  const DashboardScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    return Screen(
      title: t('nav.overview'),
      onRefresh: () => refresh(site),
      children: [
        if (site.store.projects().isEmpty)
          Padding(padding: const EdgeInsets.only(bottom: 20), child: Empty(t('today.no_projects')))
        else
          Known(ask: (works) => works.figure('overview'), builder: (context, figure) => FigureView(figure)),
        const SizedBox(height: 20),
        Known(
          quiet: true,
          waiting: const SizedBox.shrink(),
          ask: (works) => works.figures(),
          builder: (context, all) =>
              Section(title: t('app.menu_figures'), child: ItemList(figuresOf('home', all.figures))),
        ),
      ],
    );
  }
}

/// Every page of the app in one place, with a search.
class MenuScreen extends StatefulWidget {
  const MenuScreen({super.key});

  @override
  State<MenuScreen> createState() => _MenuScreenState();
}

class _MenuScreenState extends State<MenuScreen> {
  String _words = '';

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, me = site.me;
    final words = _words.trim().toLowerCase(), news = me?.unreadNotificationsCount ?? 0;
    final settings = [
      MenuItem(
        Icons.notifications_outlined,
        news == 0 ? t('nav.notifications') : '${t('nav.notifications')} (${t.num_(news)})',
        () => const NewsScreen(),
      ),
      MenuItem(Icons.settings_outlined, t('nav.settings'), () => const SettingsScreen()),
    ];
    return Screen(
      title: t('app.menu_all'),
      children: [
        Padding(
          padding: const EdgeInsets.only(bottom: 18),
          child: TextField(
            decoration: InputDecoration(prefixIcon: const Icon(Icons.search), labelText: t('app.menu_find')),
            onChanged: (value) => setState(() => _words = value),
          ),
        ),
        if (words.isEmpty) ...[
          Section(title: t('app.menu_main'), child: Tiles(mainItems(site, t))),
          Section(
            title: t('app.menu_settings'),
            note: (site.rights?.companyManage ?? false) ? t('app.on_web') : null,
            child: ItemList(settings),
          ),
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
                  const SizedBox(height: 10),
                  Doing(label: t('nav.logout'), icon: Icons.logout, work: () => signOut(context)),
                ],
              ),
            ),
        ] else
          WithKinds(
            builder: (context, kinds) => Known(
              ask: (works) => works.figures(),
              builder: (context, all) {
                final found = <String, MenuItem>{
                  for (final item in [
                    MenuItem(Icons.dashboard_outlined, t('nav.overview'), () => const DashboardScreen()),
                    ...mainItems(site, t),
                    for (final area in Area.values) ...[
                      ...toolsOf(site, t, area),
                      ...booksOf(site, t, area.name, kinds.values),
                      ...figuresOf(area.name, all.figures),
                    ],
                    ...figuresOf('home', all.figures),
                    ...settings,
                  ])
                    if (item.name.toLowerCase().contains(words)) item.name: item,
                };
                return found.isEmpty ? Empty(t('works.nothing_found')) : ItemList([...found.values]);
              },
            ),
          ),
      ],
    );
  }
}
