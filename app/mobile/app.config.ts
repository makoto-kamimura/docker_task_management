import type { ConfigContext, ExpoConfig } from "expo/config";

// app.json をもとにして、公開リポジトリに書かない値と、ビルドする人によって変わる設定だけを環境変数で上書きする。
// アプリの中の JS からは読まないので、名前に EXPO_PUBLIC_ を付けない (付けるとバンドルに埋め込まれる)。
// どちらも未設定なら app.json の値のまま。
//
// APP_BUNDLE_ID: iOS の bundleIdentifier と Android の package に使う。
//   Watch のアプリと App Group は、この ID から作る (targets/ の設定と _shared/AppGroup.swift)。
// IOS_PUSH_ENABLED: false にすると、iOS のビルドにプッシュ通知の権限 (aps-environment) を付けない。
//   無料の Apple Account はこの権限で署名できないため、手元の実機で試すときに使う。
export default ({ config }: ConfigContext): ExpoConfig => {
  const appId = process.env.APP_BUNDLE_ID;
  const result = { ...config } as ExpoConfig;
  if (appId) {
    result.ios = { ...config.ios, bundleIdentifier: appId };
    result.android = { ...config.android, package: appId };
  }
  if (process.env.IOS_PUSH_ENABLED === "false") {
    result.plugins = withoutIosPush(config.plugins);
  }
  return result;
};

function withoutIosPush(plugins: ExpoConfig["plugins"]): ExpoConfig["plugins"] {
  return plugins?.map((plugin) => {
    const [name, options] = Array.isArray(plugin) ? plugin : [plugin];
    if (name !== "expo-notifications") return plugin;
    return [name, { ...options, enableRemoteNotifications: false }];
  });
}
