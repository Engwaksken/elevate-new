import 'package:flutter_test/flutter_test.dart';
import 'package:elevateher360_participant/services/app_link_service.dart';

void main() {
  AppLinkTarget? parse(String url) => AppLinkService.parse(Uri.parse(url));
  const base = 'https://site.elevateher360.org';

  test('course, job and event pages open their screens', () {
    expect(parse('$base/learning/courses/12'), const AppLinkTarget(AppLinkKind.course, 12));
    expect(parse('$base/jobs/5?utm_source=whatsapp'), const AppLinkTarget(AppLinkKind.job, 5));
    expect(parse('$base/events/3'), const AppLinkTarget(AppLinkKind.event, 3));
  });

  test('list pages open the lists', () {
    expect(parse('$base/learning'), const AppLinkTarget(AppLinkKind.courses));
    expect(parse('$base/jobs'), const AppLinkTarget(AppLinkKind.jobs));
    expect(parse('$base/jobs/saved'), const AppLinkTarget(AppLinkKind.jobs));
    expect(parse('$base/events/'), const AppLinkTarget(AppLinkKind.events));
    expect(parse('$base/library/9'), const AppLinkTarget(AppLinkKind.library));
    expect(parse('$base/app'), const AppLinkTarget(AppLinkKind.home));
  });

  test('other sites and pages are left alone', () {
    expect(parse('https://example.com/jobs/5'), isNull);
    expect(parse('$base/privacy-policy'), isNull);
    expect(parse('ftp://site.elevateher360.org/jobs/5'), isNull);
  });
}
