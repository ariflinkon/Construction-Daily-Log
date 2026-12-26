import 'base.dart';
import 'sign_in.dart';
import 'today.dart';
import 'works/menu.dart';

class SiteLog extends StatelessWidget {
  const SiteLog(this.site, {super.key});

  final Site site;

  @override
  Widget build(BuildContext context) => SiteScope(
    site: site,
    child: Builder(
      builder: (context) {
        final site = Site.of(context);
        return MaterialApp(
          // Another person, or nobody: every page of the one before is gone.
          key: ObjectKey(site.stage == Stage.ready ? site.store : site.stage),
          title: 'Construction Management',
          debugShowCheckedModeBanner: false,
          theme: siteLogTheme(Brightness.light),
          darkTheme: siteLogTheme(Brightness.dark),
          themeMode: ThemeMode.values.byName(site.theme),
          locale: Locale(site.texts.locale),
          supportedLocales: const [Locale('bn'), Locale('en')],
          localizationsDelegates: GlobalMaterialLocalizations.delegates,
          home: switch (site.stage) {
            Stage.starting => const Scaffold(),
            Stage.signIn => const SignInScreen(),
            Stage.ready => const Home(),
          },
        );
      },
    ),
  );
}

class Home extends StatefulWidget {
  const Home({super.key});

  @override
  State<Home> createState() => _HomeState();
}

class _HomeState extends State<Home> {
  String _at = 'today';

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    final news = site.me?.unreadNotificationsCount ?? 0, rights = site.rights;
    (String, String, Widget, Widget, Widget) place(
      String name,
      String label,
      IconData icon,
      IconData on,
      Widget page,
    ) => (name, label, Icon(icon), Icon(on), page);
    // The first page, three of what this person uses most, and the way to everything.
    final places = [
      place('today', t('nav.today'), Icons.today_outlined, Icons.today, const TodayScreen()),
      ...[
        if (site.works.has('dashboard'))
          place('dashboard', t('nav.overview'), Icons.dashboard_outlined, Icons.dashboard, const DashboardScreen()),
        for (final (area, may, icon) in [
          (Area.money, rights?.moneySee, Icons.payments),
          (Area.people, rights?.peopleWrite, Icons.groups),
          (Area.store, rights?.storeSee, Icons.warehouse),
          (Area.schedule, rights?.read, Icons.calendar_month),
        ])
          if (may ?? false) place(area.name, area.title(t), area.icon, icon, AreaScreen(area)),
      ].take(3),
      (
        'menu',
        t('app.menu_all'),
        Badge(isLabelVisible: news > 0, label: Text(t.num_(news)), child: const Icon(Icons.grid_view_outlined)),
        const Icon(Icons.grid_view_rounded),
        const MenuScreen(),
      ),
    ];
    final found = places.indexWhere((one) => one.$1 == _at), at = found < 0 ? 0 : found;
    final page = IndexedStack(
      index: at,
      children: [
        // The others are built when somebody goes there.
        for (final (n, (name, _, _, _, page)) in places.indexed)
          _seen.contains(name) || n == at ? page : const SizedBox.shrink(),
      ],
    );
    void choose(int place) => setState(() {
      _at = places[place].$1;
      _seen.add(_at);
    });
    return PopScope(
      canPop: at == 0,
      onPopInvokedWithResult: (popped, _) => popped ? null : choose(0),
      child: MediaQuery.sizeOf(context).width >= 700
          ? Row(
              children: [
                Material(
                  color: context.tones.sheet,
                  child: SafeArea(
                    right: false,
                    child: NavigationRail(
                      backgroundColor: context.tones.sheet,
                      indicatorColor: context.tones.noteWash,
                      labelType: NavigationRailLabelType.all,
                      selectedIndex: at,
                      onDestinationSelected: choose,
                      destinations: [
                        for (final (_, name, icon, selected, _) in places)
                          NavigationRailDestination(icon: icon, selectedIcon: selected, label: Text(name)),
                      ],
                    ),
                  ),
                ),
                Expanded(child: page),
              ],
            )
          : Scaffold(
              body: page,
              // Five names beside each other have no room for larger letters. The page itself has them.
              bottomNavigationBar: MediaQuery.withClampedTextScaling(
                maxScaleFactor: 1.1,
                child: NavigationBar(
                  selectedIndex: at,
                  onDestinationSelected: choose,
                  destinations: [
                    for (final (_, name, icon, selected, _) in places)
                      NavigationDestination(icon: icon, selectedIcon: selected, label: name),
                  ],
                ),
              ),
            ),
    );
  }

  final Set<String> _seen = {'today'};
}
