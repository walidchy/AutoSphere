import '../constants/api_constants.dart';

const _publicStoragePrefixes = {
  'avatars',
  'categories',
  'drivers',
  'products',
  'stores',
};

String? normalizeMediaUrl(String? url) {
  final raw = url?.trim();
  if (raw == null || raw.isEmpty) return null;

  final uri = Uri.tryParse(raw);
  if (uri == null) return raw;

  // Relative paths from API, e.g. /storage/products/abc.png
  if (!uri.hasScheme) {
    return _normalizeStoragePath(raw);
  }

  // Absolute storage URLs, e.g. http://localhost:8000/storage/products/abc.png
  if (uri.path.startsWith('/storage/')) {
    return _buildMediaProxyUrl(uri.path);
  }

  return raw;
}

String _normalizeStoragePath(String raw) {
  final normalized = raw.startsWith('/') ? raw : '/$raw';
  final publicPath = normalized.startsWith('/storage/')
      ? normalized.replaceFirst('/storage/', '')
      : normalized.replaceFirst('/', '');
  final firstSegment = publicPath.split('/').first;

  if (normalized.startsWith('/storage/') ||
      _publicStoragePrefixes.contains(firstSegment)) {
    return _buildMediaProxyUrl(publicPath);
  }

  return '${ApiConstants.baseOrigin}$normalized';
}

String _buildMediaProxyUrl(String storagePath) {
  final normalized = storagePath.startsWith('/')
      ? storagePath
      : '/$storagePath';
  final publicPath = normalized.startsWith('/storage/')
      ? normalized.replaceFirst('/storage/', '')
      : normalized.replaceFirst('/', '');

  final encodedSegments = publicPath
      .split('/')
      .where((segment) => segment.isNotEmpty)
      .map(Uri.encodeComponent)
      .join('/');

  return '${ApiConstants.baseOrigin}/api/media/$encodedSegments';
}
