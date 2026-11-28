# Expo HAS CHANGED

Read the exact versioned docs at https://docs.expo.dev/versions/v58.0.0/ before writing any code.

SDK was downgraded from 57 to 54 (2026-07-16) to match the other demo apps' Expo Go client
version (see docs/demo-apps-task.md §9), and raised to 58 (2026-11-25) together with every other
demo app. Keep it on the same SDK as the other demo apps, and confirm Expo Go on the test devices
supports it before changing it.

# npm install needs --legacy-peer-deps

`react-dom` and `expo-font` are direct dependencies, pinned to the versions SDK 58 expects
(`react-dom@19.3.0`, `expo-font@~58.0.12`). Without them npm resolves the peer dependencies to
newer versions (for example `react-dom@19.3.1`, which wants `react@^19.3.1`), the lock file stops
matching `package.json` and `npm ci` (CI) fails. If `npm install` or `npx expo install <pkg>` still
fails with ERESOLVE, run it with `--legacy-peer-deps` (`npx expo install <pkg> -- --legacy-peer-deps`).

# Shared code lives in app/web/src/shared

Types, API calls, query keys/invalidation, schedule/task/timer logic and UI copy are shared
with the web app and imported as `@shared/*` (tsconfig `paths` + `metro.config.js`
`watchFolders`). Change behaviour there, not by forking it here, so Web / iOS stay identical.
Never import npm packages from that directory (it would resolve against app/web/node_modules).
The Apple Watch targets can't import TypeScript: the default duration, result options and copy
are mirrored in `targets/_shared/Models.swift` / `Copy.swift` — update both together.

# Watch targets need @expo/prebuild-config at the top level

`@bacons/apple-targets` 4.x requires `@expo/prebuild-config` from its own location. SDK 58 hoists
it to `node_modules/@expo/prebuild-config`, so it is not a direct dependency (expo-doctor flags it
if it is). If `expo prebuild` fails with `Cannot find module '@expo/prebuild-config/...'`, it has
been nested again: the watch app silently drops out of iOS builds until that is fixed.
