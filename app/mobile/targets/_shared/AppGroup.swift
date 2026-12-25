import Foundation

enum AppGroup {
    /// group.<iPhone のアプリの Bundle ID>（app.config.ts の APP_BUNDLE_ID に合わせて変わる）。
    /// Watch のアプリは <ID>.watch、コンプリケーションは <ID>.watch.widget なので、その部分を除く
    static let identifier: String = {
        let id = Bundle.main.bundleIdentifier ?? ""
        for suffix in [".watch.widget", ".watch"] where id.hasSuffix(suffix) {
            return "group." + id.dropLast(suffix.count)
        }
        return "group." + id
    }()

    static var userDefaults: UserDefaults {
        UserDefaults(suiteName: identifier) ?? .standard
    }
}
