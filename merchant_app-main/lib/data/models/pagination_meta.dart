class PaginationMeta {
  final int currentPage;
  final int lastPage;
  final int total;

  const PaginationMeta({
    required this.currentPage,
    required this.lastPage,
    required this.total,
  });

  factory PaginationMeta.fromJson(Map<String, dynamic>? json) {
    return PaginationMeta(
      currentPage: int.tryParse(json?['current_page'].toString() ?? '') ?? 1,
      lastPage: int.tryParse(json?['last_page'].toString() ?? '') ?? 1,
      total: int.tryParse(json?['total'].toString() ?? '') ?? 0,
    );
  }

  static const empty = PaginationMeta(currentPage: 1, lastPage: 1, total: 0);
}
