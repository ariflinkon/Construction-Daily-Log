import 'base.dart';
import 'history.dart';
import 'more.dart';
import 'sign_in.dart';
import 'today.dart';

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
          title: 'Site Log',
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
  int _at = 0;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final news = Site.of(context).me?.unreadNotificationsCount ?? 0;
    Widget more(IconData icon) => Badge(isLabelVisible: news > 0, label: Text(t.num_(news)), child: Icon(icon));
    final places = [
      (t('nav.today'), const Icon(Icons.today_outlined), const Icon(Icons.today)),
      (t('nav.history'), const Icon(Icons.history), const Icon(Icons.history)),
      (t('nav.more'), more(Icons.menu), more(Icons.menu)),
    ];
    final page = IndexedStack(index: _at, children: const [TodayScreen(), HistoryScreen(), MoreScreen()]);
    void choose(int place) => setState(() => _at = place);
    return PopScope(
      canPop: _at == 0,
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
                      selectedIndex: _at,
                      onDestinationSelected: choose,
                      destinations: [
                        for (final (name, icon, selected) in places)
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
              bottomNavigationBar: NavigationBar(
                selectedIndex: _at,
                onDestinationSelected: choose,
                destinations: [
                  for (final (name, icon, selected) in places)
                    NavigationDestination(icon: icon, selectedIcon: selected, label: name),
                ],
              ),
            ),
    );
  }
}
