import 'package:material_ui/material_ui.dart';

/// The colours of the web app (resources/css/app.css), named by what they mean.
@immutable
class Tones extends ThemeExtension<Tones> {
  const Tones({
    required this.paper,
    required this.sheet,
    required this.sunk,
    required this.ink,
    required this.soft,
    required this.line,
    required this.edge,
    required this.teal,
    required this.onTeal,
    required this.good,
    required this.goodWash,
    required this.gap,
    required this.gapWash,
    required this.stop,
    required this.stopWash,
    required this.noteWash,
  });

  final Color paper,
      sheet,
      sunk,
      ink,
      soft,
      line,
      edge,
      teal,
      onTeal,
      good,
      goodWash,
      gap,
      gapWash,
      stop,
      stopWash,
      noteWash;

  /// At most once on a screen.
  static const lime = Color(0xffd8ff85);
  static const onLime = Color(0xff0a211f);

  static const light = Tones(
    paper: Color(0xfff4f7f1),
    sheet: Color(0xffffffff),
    sunk: Color(0xffedf2e9),
    ink: Color(0xff0b0d0c),
    soft: Color(0xff55605b),
    line: Color(0xffe1e7de),
    edge: Color(0xff83928a),
    teal: Color(0xff2a4e45),
    onTeal: Color(0xffffffff),
    good: Color(0xff14683f),
    goodWash: Color(0xffe4f4e3),
    gap: Color(0xffa34a05),
    gapWash: Color(0xfffdf1e3),
    stop: Color(0xffb42318),
    stopWash: Color(0xfffdecea),
    noteWash: Color(0xffeaf1ea),
  );

  static const dark = Tones(
    paper: Color(0xff081715),
    sheet: Color(0xff0e2421),
    sunk: Color(0xff16312d),
    ink: Color(0xffedf3ea),
    soft: Color(0xffa9bab2),
    line: Color(0xff213f3a),
    edge: Color(0xff6f8880),
    teal: Color(0xffb9e36a),
    onTeal: Color(0xff0a211f),
    good: Color(0xff84dba6),
    goodWash: Color(0xff123527),
    gap: Color(0xfff0a657),
    gapWash: Color(0xff382711),
    stop: Color(0xfff7968c),
    stopWash: Color(0xff3c1a17),
    noteWash: Color(0xff15332e),
  );

  @override
  Tones copyWith() => this;

  @override
  Tones lerp(Tones? other, double t) => t < 0.5 || other == null ? this : other;
}

extension TonesOf on BuildContext {
  Tones get tones => Theme.of(this).extension<Tones>()!;
}

ThemeData siteLogTheme(Brightness brightness) {
  final tones = brightness == Brightness.light ? Tones.light : Tones.dark;
  const package = 'packages/sitelog_core/';
  const body = TextStyle(
    fontFamily: '${package}Outfit',
    fontFamilyFallback: ['${package}NotoSansBengali'],
    letterSpacing: 0,
    // Bangla needs room above and below the line.
    height: 1.55,
    leadingDistribution: TextLeadingDistribution.even,
    fontFeatures: [FontFeature.tabularFigures()],
  );
  const display = TextStyle(
    fontFamily: '${package}Outfit',
    fontFamilyFallback: ['${package}AnekBangla', '${package}NotoSansBengali'],
    letterSpacing: 0,
    height: 1.35,
    leadingDistribution: TextLeadingDistribution.even,
  );
  TextStyle say(double size, {Color? color, int weight = 400}) => body.copyWith(
    fontSize: size,
    color: color ?? tones.ink,
    fontWeight: FontWeight(weight),
    fontVariations: [FontVariation.weight(weight.toDouble())],
  );
  TextStyle head(double size) => display.copyWith(
    fontSize: size,
    color: tones.ink,
    fontWeight: FontWeight.w600,
    fontVariations: const [FontVariation.weight(600)],
  );
  final text = TextTheme(
    headlineMedium: head(26),
    headlineSmall: head(22),
    titleLarge: head(20),
    titleMedium: head(18),
    titleSmall: say(16, weight: 550),
    bodyLarge: say(16),
    bodyMedium: say(16),
    bodySmall: say(14, color: tones.soft),
    labelLarge: say(16, weight: 550),
    labelMedium: say(14, weight: 500),
    labelSmall: say(13, weight: 500),
  );
  final shape = RoundedRectangleBorder(borderRadius: BorderRadius.circular(10));
  OutlineInputBorder border(Color color, [double width = 1]) => OutlineInputBorder(
    borderRadius: BorderRadius.circular(10),
    borderSide: BorderSide(color: color, width: width),
  );
  return ThemeData(
    useMaterial3: true,
    brightness: brightness,
    colorScheme: ColorScheme(
      brightness: brightness,
      primary: tones.teal,
      onPrimary: tones.onTeal,
      primaryContainer: tones.noteWash,
      onPrimaryContainer: tones.ink,
      secondary: tones.teal,
      onSecondary: tones.onTeal,
      secondaryContainer: tones.noteWash,
      onSecondaryContainer: tones.ink,
      error: tones.stop,
      onError: tones.sheet,
      errorContainer: tones.stopWash,
      onErrorContainer: tones.stop,
      surface: tones.paper,
      onSurface: tones.ink,
      onSurfaceVariant: tones.soft,
      surfaceContainerLowest: tones.sheet,
      surfaceContainerLow: tones.sheet,
      surfaceContainer: tones.sheet,
      surfaceContainerHigh: tones.sheet,
      surfaceContainerHighest: tones.sunk,
      outline: tones.edge,
      outlineVariant: tones.line,
      surfaceTint: Colors.transparent,
    ),
    scaffoldBackgroundColor: tones.paper,
    textTheme: text,
    extensions: [tones],
    splashFactory: InkRipple.splashFactory,
    dividerTheme: DividerThemeData(color: tones.line, space: 1, thickness: 1),
    appBarTheme: AppBarTheme(
      backgroundColor: tones.paper,
      foregroundColor: tones.ink,
      elevation: 0,
      scrolledUnderElevation: 0,
      centerTitle: false,
      titleTextStyle: text.titleLarge,
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        minimumSize: const Size(64, 52),
        shape: shape,
        textStyle: text.labelLarge,
        padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 10),
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        minimumSize: const Size(64, 48),
        shape: shape,
        textStyle: text.labelLarge,
        foregroundColor: tones.ink,
        backgroundColor: tones.sheet,
        side: BorderSide(color: tones.edge),
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
      ),
    ),
    textButtonTheme: TextButtonThemeData(
      style: TextButton.styleFrom(
        minimumSize: const Size(48, 48),
        shape: shape,
        textStyle: text.labelLarge,
        foregroundColor: tones.teal,
      ),
    ),
    iconButtonTheme: IconButtonThemeData(
      style: IconButton.styleFrom(minimumSize: const Size(48, 48), foregroundColor: tones.teal),
    ),
    inputDecorationTheme: InputDecorationThemeData(
      filled: true,
      fillColor: tones.sheet,
      border: border(tones.edge),
      enabledBorder: border(tones.edge),
      focusedBorder: border(tones.teal, 2),
      errorBorder: border(tones.stop),
      focusedErrorBorder: border(tones.stop, 2),
      errorMaxLines: 4,
      helperMaxLines: 4,
      hintStyle: text.bodyLarge!.copyWith(color: tones.soft),
      labelStyle: text.bodyLarge!.copyWith(color: tones.soft),
      contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: tones.sheet,
      indicatorColor: tones.noteWash,
      elevation: 0,
      labelTextStyle: WidgetStatePropertyAll(text.labelSmall),
    ),
    dialogTheme: DialogThemeData(
      backgroundColor: tones.sheet,
      titleTextStyle: text.titleLarge,
      contentTextStyle: text.bodyLarge,
    ),
    bottomSheetTheme: BottomSheetThemeData(backgroundColor: tones.sheet, showDragHandle: true),
    snackBarTheme: SnackBarThemeData(
      behavior: SnackBarBehavior.floating,
      contentTextStyle: say(16, color: tones.paper),
      backgroundColor: tones.ink,
    ),
    listTileTheme: ListTileThemeData(
      titleTextStyle: text.titleSmall,
      subtitleTextStyle: text.bodySmall,
      iconColor: tones.soft,
      minVerticalPadding: 12,
    ),
  );
}
