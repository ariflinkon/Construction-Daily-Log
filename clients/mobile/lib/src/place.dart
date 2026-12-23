import 'base.dart';
import 'phone.dart';

/// Says what the place is for before the phone asks, the first time. Null when the person says no.
Future<Place?> askPlace(BuildContext context) async {
  final site = Site.read(context), t = site.texts;
  if (site.store.fact('place_told') == null) {
    final yes = await ask(
      context,
      title: t('app.place_title'),
      text: t('app.place_text'),
      yes: t('app.place_yes'),
      no: t('app.place_without'),
    );
    if (!yes) {
      return null;
    }
    site.store.setFact('place_told', '1');
  }
  return site.phone.place();
}
