import 'base.dart';
import 'update.dart';

class SignInScreen extends StatefulWidget {
  const SignInScreen({super.key});

  @override
  State<SignInScreen> createState() => _SignInScreenState();
}

class _SignInScreenState extends State<SignInScreen> {
  bool _busy = false;
  ApiError? _problem;

  Future<void> _go() async {
    setState(() {
      _busy = true;
      _problem = null;
    });
    try {
      await Site.read(context).signIn();
    } on SignInStopped {
      // They know that they stopped.
    } on ApiError catch (error) {
      _problem = error;
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final site = Site.of(context);
    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 440),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 16,
                children: [
                  const Align(alignment: AlignmentDirectional.centerStart, child: Logo()),
                  Semantics(header: true, child: Text(t('app.welcome'), style: context.styles.headlineMedium)),
                  Text(t('app.welcome_text')),
                  if (_problem != null) Notice(_problem!.text(t.locale), tone: Tone.stop),
                  Press(t('app.sign_in'), look: Look.full, big: true, busy: _busy, onPressed: _busy ? null : _go),
                  Text(t('app.sign_in_note'), style: TextStyle(color: context.tones.soft)),
                  const SizedBox(height: 8),
                  Wrap(
                    alignment: WrapAlignment.spaceBetween,
                    children: [
                      Press(
                        t.isBangla ? 'English' : 'বাংলা',
                        look: Look.quiet,
                        icon: Icons.translate,
                        onPressed: () => site.setLocale(t.isBangla ? 'en' : 'bn'),
                      ),
                      Press(
                        t('account.privacy'),
                        look: Look.quiet,
                        onPressed: () => site.phone.open(privacyPage(site)),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class Logo extends StatelessWidget {
  const Logo({super.key});

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: ClipRRect(
      borderRadius: BorderRadius.circular(18),
      child: Image.asset('assets/icon.png', width: 72, height: 72),
    ),
  );
}
