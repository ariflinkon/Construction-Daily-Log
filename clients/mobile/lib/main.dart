import 'package:flutter/widgets.dart';

import 'src/background.dart';
import 'src/home.dart';
import 'src/phone.dart';
import 'src/site.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await prepareBackground();
  final site = Site(RealPhone());
  runApp(SiteLog(site));
  await site.start();
}
