# Google Play and the App Store

The owner puts the app in the stores. This page says what to prepare, what to answer in the forms, and which choices are open. Rules of the stores change, so read the linked form again on the day. Checked on 22 December 2026.

## What the app already does for the stores

| Rule | How it is met |
|---|---|
| New Android version | Built for API 36, works from Android 7 (API 24). Google raises this every August; API 37 is expected by August 2027 |
| App Bundle | GitHub builds an `.aab` beside the `.apk`, both with pages of 16 KB |
| Account deletion | In the app: All menus → Settings. On the web: `https://geckox.net/construction-management/delete-account` |
| Privacy text | `https://geckox.net/construction-management/privacy`, also linked in the app |
| No way to buy | No price, no buying button and no link to one, on both systems |
| Photos | The system's own photo picker. No permission to read all photos |
| Microphone and camera | Asked when first used, with the reason |
| Location | Only while a button is pressed: arriving at a site, leaving it, or giving the place of a project. The app says why before the phone asks, works without it, and never asks for the place in the background |
| Own updates | An app from Google Play only opens Google Play. A file from geckox.net opens geckox.net |
| Tablets and large text | Every page also works wide, turned, and with letters twice as large |
| Apple's privacy file | `ios/Runner/PrivacyInfo.xcprivacy` |

## The key for Android

Make it once, on your own computer, and never in GitHub Actions:

```
keytool -genkeypair -v -keystore sitelog-upload.jks -alias upload -keyalg RSA -keysize 4096 -validity 10000
```

Keep the file and its password in two safe places. In the repository on GitHub: Settings → Secrets and variables → Actions, add

- `ANDROID_KEYSTORE`: the output of `base64 -w0 sitelog-upload.jks`
- `ANDROID_KEY_PROPERTIES`: three lines, `storePassword=…`, `keyPassword=…`, `keyAlias=upload`

The next build on `main` is then signed with it and is called "Construction". Without the secrets the build is "Construction TEST" with the id `net.geckox.sitelog.test`. It can stand beside the real app and must not go to a store.

In Play Console choose **Play App Signing**. A lost upload key can then be replaced. A copy from geckox.net is signed with your key and a copy from Google Play with Google's, unless you give Google the same key. Decide this before the first release: with two keys, a phone cannot change from one to the other without removing the app.

## Google Play, step by step

1. Open a developer account (25 USD, once). An **organization** account needs a D-U-N-S number. A new **personal** account must first run a closed test with at least 12 people for 14 days.
2. Create the app: "Construction Management", Bangla and English, free, app and not game.
3. Fill in the forms with the answers below.
4. Upload `app-release.aab` to internal testing, then closed testing, then production.
5. Give the reviewer a sign-in under **App access**: a test account at geckox.net with a package. Without it the app is refused, because nothing works before sign-in.

### Data safety

| Question | Answer |
|---|---|
| Is data collected? | Yes. It is sent over HTTPS |
| Can people ask for deletion? | Yes, in the app and at the address above |
| Personal info | Name, e-mail address. For the account |
| Photos | Those the person adds. For the app to work |
| Audio | Voice recordings the person makes. For the app to work |
| App activity, other content | Notes and daily logs. For the app to work |
| Device or other ids | An id of the installation, for the number of devices in the plan |
| Location | Precise and approximate, optional, only while the app is used: for the attendance of staff at a site and the place of a project. For the app to work |
| Financial info | Other financial info: what the company writes about its own bills, payments and wages. For the app to work |
| Files and docs | Drawings, bills and papers the person adds. For the app to work |
| Contacts, advertising id | Not collected. Names of workers and suppliers are typed by the person, not read from the phone |
| Shared with others? | Google (Gemini) processes voice and photos for GeckoX. That is a service provider in Google's words, so "not shared". Have your lawyer read this together with the privacy text |

### Foreground service

The app keeps recording while the screen is off. Play Console asks why it needs a foreground service of the type **microphone**. It has none for location: the one that a library brings is taken out in the manifest. Answer: "The person starts a voice note about the building site and puts the phone in the pocket. A notification shows that it records and lets them stop it." A short video of this is asked for.

### Other forms

No advertisements. Content rating: a tool, nothing to declare. Age: 18 and over, it is made for work. AI: the app makes text from the person's own voice and photos, and a person approves it before it is official.

## App Store

1. Apple Developer account, 99 USD a year.
2. The build here is made without signing, to prove that it builds. To send it you need a Mac with Xcode, or signing secrets that a workflow uses. That is a small later step. Build with `BYPASS_PERMISSION_LOCATION_ALWAYS=1 flutter build ipa`, so that the app does not contain the question for the place in the background, which Apple would ask about.
3. Privacy answers: the same list as above. All of it is linked to the person, and none of it is used for tracking.
4. The reviewer needs the same test account.

### The open choice: buying

The app only opens what was bought at geckox.net. Apple may still ask for its own in-app purchase for a subscription of this kind.

| Choice | For | Against |
|---|---|---|
| **A. As it is now** | No fee, one way of paying, ready | Apple may refuse. Then answer that it is a tool for companies, bought by the company and not by the person (their rule 3.1.3) |
| B. Add in-app purchase on iPhone | The safest with Apple | Apple keeps a part of each sale, prices become higher, and the License Panel must learn a second way of paying |
| C. Android only at first | Quickest | No iPhone users |

Recommended: Google Play first, then A for Apple, and B only if Apple insists.

On Google Play the same way of working is allowed as long as the app does not lead people to buying elsewhere. So never add a price or a link to the plans page to the app.

## Outside the stores

The `.apk` can also be offered at geckox.net: Admin → Catalog → Construction Management → App releases. Google is introducing a check of developers for apps outside Google Play as well, so register the app's id and key in the Android developer console when it reaches your country.

## Pictures and texts for the store page

Pictures of every page in both languages are made by the tests: `clients/mobile/test/goldens`, and from a real Android in the files of the `apps` workflow. They use made-up data labelled as an example. Do not write numbers of customers or praise that nobody gave.
