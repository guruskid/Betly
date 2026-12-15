# Betly Mobile

A native Flutter app for Android and iOS that brings the Betly football
intelligence product to the phone: onboarding, guest browsing, account auth,
the prediction desk, club-by-club market analysis, the bet slip, plans,
the public settlement record, a bet-code analyzer and an in-app inbox.

The app mirrors the Betly website — same warm paper canvas, forest brand band,
Sora headlines, Instrument Sans copy and mono data labels. It opens with the
website-style preloader, walks new users through onboarding and then loads a
live API snapshot (with an explicitly labelled demo fallback). **No booking
code is ever fabricated**.

## Design

| Token | Light | Dark |
| --- | --- | --- |
| Canvas | `#F5F7F4` | `#0D110E` |
| Surface | `#FFFFFF` | `#151A16` |
| Ink | `#1C1E19` | `#F1F4EE` |
| Brand | `#1F7A4D` | `#57B585` |
| Brand deep | `#0D3926` | `#0B2C1E` |
| Brand soft | `#EDF4EE` | `#173224` |
| Amber | `#B18A3D` | `#D9B266` |
| Rose | `#B45F5F` | `#D98A86` |
| Sky | `#4C8795` | `#83B6C6` |
| Line | `#E8ECE7` | `#252E26` |

- **Display:** Sora 600/700, tight tracking, for headlines and big numbers.
- **Body:** Instrument Sans 400/500/600, calm interface copy.
- **Data:** JetBrains Mono 400/500/600, uppercase micro-labels, probabilities,
  kick-off times and model probabilities.
- **Shape:** 9 px chips, 12 px controls, 14 px cards, 16 px bands, pills for
  status.
- **Spacing:** 4 / 8 / 12 / 16 / 20 / 24 / 32 px.
- **Motion:** 200–900 ms ease-out; probability rings and meters animate once
  on entry; the live indicator pulses gently.

The tab bar holds five destinations: Today, Predictions, Analyzer, Results and
You. The bet slip is intentionally **not** a tab: it lives in a floating
right-hand action with a live selection count, the same place users expect a
slip to be while browsing. The count also appears on the desk's Bet slip
button and in the add confirmation.

### Screens

| | |
| --- | --- |
| ![Today](design/01-today.png) | ![Predictions](design/02-predictions.png) |
| **Prediction desk** — date band, accuracy, search, date windows and the card sorted strongest first. | **Predictions** — full fixture feed with search, date windows and league filters. |
| ![Match analysis](design/03-match-analysis.png) | ![Bet slip](design/04-bet-slip.png) |
| **Match analysis** — model lean, probability board, rationale, form and H2H. | **Bet slip** — one market per fixture and combined model probability. |
| ![Create slip](design/13-create-slip.png) | ![Slip ready](design/14-slip-ready.png) |
| **Create slip** — choose Bet9ja, BetKing or SportyBet and request the code. Stake is entered on the bookmaker site. | **Slip ready** — review the selections; the code panel fills only after bookmaker confirmation. |
| ![Track record](design/05-track-record.png) | ![Account](design/06-account.png) |
| **Track record** — compact performance panel, filters and the public result log. | **Account** — plan, appearance, preferences and safer-play controls. |
| ![Analyzer](design/07-analyzer.png) | ![Analyzer result](design/12-analyzer-result.png) |
| **Bet-code analyzer** — choose Bet9ja, BetKing or SportyBet, paste a code and grade the slip. | **Suggestions** — swaps ranked ahead of confirmations, weak-leg flags and a full leg-by-leg breakdown. |
| ![Notifications](design/09-notifications.png) | ![Sign in](design/08-sign-in.png) |
| **Notifications** — unread filters, picks, settlements and model updates. | **Sign in** — demo member session with validation states. |
| ![Today dark](design/10-today-dark.png) | ![Account dark](design/11-account-dark.png) |
| **Dark theme** — the desk and slip at night. | **Dark theme** — account and preferences. |

The app icon is at [`design/app-icon.png`](design/app-icon.png).

## Auth, guest mode and plans

- **Onboarding** is shown once per install and persisted in app storage. It
  offers **Explore as guest** and **Sign in**.
- **Guest mode** can browse the public desk, free markets, results and analyzer.
  Saved picks, notifications, account settings and slip creation prompt for
  sign-in.
- **Registration** (`POST /auth/register`) creates a free member and signs in.
- **Login** supports email/password and the backend's two-factor challenge.
- **One device at a time.** Signing in on mobile revokes the web session and
  every other mobile token. Signing in on the website revokes the mobile token
  and every other browser session. The older device is signed out immediately.
- **Plans are enforced** by the API: free/guest members see the free markets and
  up to 3 slip selections; Pro members see all 14 markets and up to 20. The app
  shows the active plan, an upgrade banner, a plan-limit prompt and a full Plans
  screen.
- **Upgrades are paid inside the app.** The Plans screen asks the API to start a
  checkout, opens the hosted gateway page in an in-app WebView, then verifies
  the reference and refreshes the member's plan. The backend chooses Paystack or
  Bachs at random from the configured gateways, so the customer sees one neutral
  secure checkout.
  Add `PAYSTACK_SECRET_KEY` and/or `BACHS_SECRET_KEY` to the Laravel `.env`.
  For local tests, prefer Paystack; Bachs requires public success/cancel URLs.
- **Pro plans auto-renew** when the gateway supports recurring billing. The
  Plans screen shows the next charge date and a **Turn off** action that keeps
  access until the paid period ends. Run `php artisan betly:sync-payment-plans`
  once after adding gateway keys so each local plan has a Paystack plan code
  and, for USD plans, a Bachs product ID. Bachs subscriptions are USD-only.
- **Demo accounts** for testing both sides:
  - Pro: `demo@betly.test` / `Demo@12345`
  - Free: `free@betly.test` / `Free@12345`

Demo credentials are convenience scaffolding for local evaluation; remove or
disable them before production.

## Native push (FCM)

The app uses Firebase Cloud Messaging for native notifications; browser push
still uses VAPID on the web.

1. Create a Firebase project and register both apps:
   - Android package: `app.betly.mobile`
   - iOS bundle: the Xcode bundle identifier.
2. Put `google-services.json` in `android/app/` and
   `GoogleService-Info.plist` in `ios/Runner/`. Both files are git-ignored.
3. In Xcode, add `GoogleService-Info.plist` to the Runner target. The project
   already includes `Runner/Runner.entitlements` with `aps-environment`, the
   *Remote notifications* background mode and a 15.0 deployment target in the
   Podfile. Confirm the **Push Notifications** capability is enabled for the
   Runner target, then upload an APNs key in Firebase for iOS.
4. On the backend, set `FIREBASE_PROJECT_ID` and either
   `FIREBASE_CREDENTIALS_PATH` or `FIREBASE_CREDENTIALS_JSON`.
5. Build on macOS with Xcode/CocoaPods:
   ```bash
   cd mobile
   flutter pub get
   cd ios && pod install && cd ..
   flutter build ios
   ```

After sign-in the app calls `POST /api/v1/mobile/devices` with its FCM token
and the platform, and stores the account-level push preference through
`PATCH /api/v1/mobile/notifications/preferences`. On sign-out it calls
`POST /api/v1/mobile/devices/unregister`. If `google-services.json` or the
Firebase plist is missing, the app still builds and runs normally; push
registration is simply skipped.

Use the **Notifications** switch in Account settings to turn native push on or
off. The switch is stored on the account, so it follows the member across
devices; turning it off also removes the device token.

## Over-the-air Dart updates (Shorebird)

Betly Mobile includes the optional `shorebird_code_push` client and checks for
patches at startup. Shorebird can patch Dart code on Android and iOS without a
new store review; native code, plugins with native code, assets and manifest
changes still require a new store release.

One-time setup on the build machine:

```bash
# Shorebird CLI is installed at ~/.shorebird/bin/shorebird
shorebird login
cd mobile
shorebird init
```

`shorebird init` creates `shorebird.yaml` and adds it to `pubspec.yaml`.

Create the store release that will receive patches:

```bash
shorebird release android --dart-define=BETLY_API_URL=https://your-domain/api/v1/mobile
shorebird release ios --dart-define=BETLY_API_URL=https://your-domain/api/v1/mobile
```

After uploading that release to Play/App Store, ship Dart-only fixes with:

```bash
shorebird patch android
shorebird patch ios
```

Do not use `flutter build apk`/`flutter build ipa` for a Shorebird-enabled
store release. The installed base must be built with `shorebird release`.

The current debug APK on the test phone is a normal Flutter build, not a
Shorebird release, so it cannot receive patches.

## Run

The mobile client talks to the Laravel mobile API. From the repository root:

```bash
# one-time/demo data
php artisan migrate --seed
php artisan db:seed --class=DemoEngagementSeeder --force
php artisan betly:generate-predictions --limit=48
php artisan betly:backfill-history --all --limit=400

# API (keep running)
php artisan serve --host=127.0.0.1 --port=8000
```

Then, on the Flutter side:

```bash
cd mobile
flutter pub get
adb reverse tcp:8000 tcp:8000   # USB-connected Android phone
flutter run
```

The app defaults to `http://127.0.0.1:8000/api/v1/mobile`; `adb reverse` makes
that work on a USB-connected phone. For an emulator or LAN setup, override:

```bash
flutter run --dart-define=BETLY_API_URL=http://10.0.2.2:8000/api/v1/mobile
# or http://<your-lan-ip>:8000/api/v1/mobile
```

Android cleartext HTTP is enabled for this local demo and iOS permits local
loads. Use HTTPS and remove those allowances for a production build.

Requires Flutter 3.50+ (Dart 3.14). Runtime packages are `http`, `flutter_svg`,
`shared_preferences` and `flutter_secure_storage`. The Sora / Instrument Sans /
JetBrains Mono files are bundled under `assets/fonts/`.

### Android toolchain

Flutter and Gradle need a **full JDK** (with `javac`), not a headless JRE. If
Gradle reports:

```
Toolchain installation '...' does not provide the required capabilities: [JAVA_COMPILER]
```

point Flutter at a complete JDK, for example Android Studio's bundled JBR:

```bash
flutter config --jdk-dir=/snap/android-studio/current/jbr
flutter doctor -v   # confirm the Java binary
```

A standalone Temurin 17 or 21 installation works equally well.

```bash
flutter analyze
flutter test
```

### Android release signing

The release build intentionally has no fallback debug signature. Configure a
release signing configuration through Gradle properties or CI secrets before
publishing to an app store. Do not commit keystores, aliases, or passwords.

## Structure

```
lib/
  core/
    theme/          palette, typography, component themes
    utils/          date, money and number formatting
    widgets/        cards, band, badges, rings, meters, sparkline, nav, slip FAB
  data/
    api/            timed JSON client and HTTP repository
    repository/     repository contract and transparent demo fallback
    models.dart     league, team, fixture, prediction, history, notification,
                    slip analysis and suggestions
    sample_data.dart
  state/
    app_state.dart  session, slip builder, notifications, analysis, appearance
  features/
    onboarding/     first-run onboarding and sign-in/guest gate
    shell/          five-tab shell and floating bet slip action
    home/           prediction desk
    matches/        fixture feed and filters
    match/          full match analysis
    builder/        bet slip, bookmaker checkout and pending-code state
    results/        track record
    account/        login, register, plans, profile and preferences
    analyzer/       bet-code analyzer and leg-by-leg grading
    notifications/  inbox and unread state
```

## Mobile API

The Laravel app exposes these versioned endpoints under
`/api/v1/mobile`:

| Method | Path | Access |
| --- | --- | --- |
| GET | `bootstrap` | public / optional auth |
| GET | `fixtures`, `fixtures/{fixture}` | public / optional auth |
| GET | `fixtures/{fixture}/analysis` | public / optional auth (queues review when missing) |
| GET | `history` | public / optional auth |
| GET | `bookmakers`, `plans` | public |
| POST | `analyzer` | public / optional auth |
| POST | `auth/register`, `auth/login`, `auth/two-factor` | public |
| GET | `auth/me` · PATCH `auth/me` · PUT `auth/password` · DELETE `auth/account` | bearer |
| POST | `auth/logout` | bearer |
| GET | `notifications` · PATCH `notifications/{id}/read` · `notifications/read-all` | bearer |
| GET | `saved-predictions` · POST `saved-predictions/{prediction}/toggle` · DELETE | bearer |
| GET/POST | `slips` · GET `slips/{share_token}` · POST `slips/{share_token}/code` | public read / bearer create |
| POST | `billing/checkout` · POST `billing/checkout/{reference}/verify` | bearer |

Plan access is enforced server-side by `PlanAccessService`; the free plan
receives eight visible prediction markets, while Pro receives the full board.
The app also mirrors the limits in its add-to-slip and create-slip flows.
Bookmaker code generation is Pro-only on both the website and the app; free
members can still copy the selection list and place it manually.

Matches without reliable model data are hidden from the prediction and live
feeds, matching the website. Fixture cards show an `AI` badge when a stored
Qwen3/deterministic review exists (`has_analysis`), and the match detail screen
shows the full AI review card (summary, team notes, market notes, model
disagreement, risks, missing information and the "not a separate prediction"
disclaimer). Opening a match without a review calls
`fixtures/{fixture}/analysis`, which queues one for the background worker and
returns the pending/ready state.

## Data boundary

`AppState` depends on the small `AppRepository` contract. `ApiAppRepository`
uses the endpoints above. The last successful public snapshot is persisted for
offline startup. Access tokens live in secure storage; passwords are never
persisted. The checkout API records the selections and requests a
bookmaker code through the existing Bet9ja/BetKing/SportyBet integrations.
Bet9ja, BetKing and SportyBet create and verify real codes through their own
guest booking flows when their feeds list the fixture. Nothing is invented.

When the API cannot be reached and no snapshot exists, the UI remains explicitly
in demo mode. Pull-to-refresh, retry banners and account sync status expose
offline/stale state rather than labelling sample data as live.
