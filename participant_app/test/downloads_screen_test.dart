import 'package:elevateher360_participant/core/learning_file.dart';
import 'package:elevateher360_participant/screens/downloads_screen.dart';
import 'package:elevateher360_participant/services/download_service.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('automatic offline copies are labelled by what they are', () {
    expect(DownloadsScreen.kindLabel(DownloadService.lessonCacheKey(4, 9)), 'Lesson file');
    expect(DownloadsScreen.kindLabel(DownloadService.assignmentCacheKey(2, 1)), 'Assignment file');
    expect(DownloadsScreen.kindLabel('${DownloadService.offlineCachePrefix}certificate_course_3'), 'Certificate');
    expect(DownloadsScreen.kindLabel('${DownloadService.offlineCachePrefix}resume_5'), 'Resume');
    expect(DownloadsScreen.kindLabel('${DownloadService.offlineCachePrefix}cover_letter_5'), 'Cover letter');
  });

  test('an automatic copy opens in the in-app reader with its saved name and path', () {
    final file = DownloadsScreen.readerFile({
      'file_name': 'Week 1 notes.pdf',
      'source_url': '/lessons/4/files/9/download?format=pdf',
    });
    expect(file.name, 'Week 1 notes.pdf');
    expect(file.viewKind, FileViewKind.pdf);
    expect(file.readerPath, '/lessons/4/files/9/download?format=pdf');
  });
}
