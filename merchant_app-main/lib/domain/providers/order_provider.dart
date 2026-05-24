import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../data/models/order_model.dart';
import '../../data/models/pagination_meta.dart';
import '../../data/repositories/order_repository.dart';

class OrderProvider extends ChangeNotifier {
  final OrderRepository _repository;

  List<OrderModel> _orders = [];
  PaginationMeta _meta = PaginationMeta.empty;
  bool _isLoading = false;
  String? _errorMessage;
  String _currentFilter = 'all';
  DateTime? _selectedDate;
  OrderModel? _selectedOrder;
  bool _isDetailLoading = false;

  OrderProvider(this._repository);

  List<OrderModel> get orders => _orders;
  PaginationMeta get meta => _meta;
  bool get isLoading => _isLoading;
  String? get errorMessage => _errorMessage;
  String get currentFilter => _currentFilter;
  DateTime? get selectedDate => _selectedDate;
  OrderModel? get selectedOrder => _selectedOrder;
  bool get isDetailLoading => _isDetailLoading;

  Future<void> fetchOrders({
    String? status,
    int? page,
    DateTime? date,
    bool applyDate = false,
  }) async {
    _isLoading = true;
    _errorMessage = null;
    if (status != null) _currentFilter = status;
    if (applyDate) {
      _selectedDate = date;
    }
    notifyListeners();

    try {
      final response = await _repository.fetchOrders(
        status: _currentFilter,
        page: page ?? _meta.currentPage,
        date: _selectedDate == null ? null : DateFormat('yyyy-MM-dd').format(_selectedDate!),
      );
      _orders = response.items;
      _meta = response.meta;
    } catch (e) {
      _errorMessage = e.toString().replaceAll('Exception: ', '');
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<void> setFilter(String status) async {
    await fetchOrders(status: status, page: 1);
  }

  Future<void> setDate(DateTime? date) async {
    await fetchOrders(page: 1, date: date, applyDate: true);
  }

  Future<void> goToPage(int page) async {
    await fetchOrders(page: page);
  }

  Future<void> fetchOrderDetail(int id) async {
    _isDetailLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      _selectedOrder = await _repository.fetchOrderDetail(id);
    } catch (e) {
      _errorMessage = e.toString().replaceAll('Exception: ', '');
    } finally {
      _isDetailLoading = false;
      notifyListeners();
    }
  }

  Future<bool> updateOrderStatus(int id, String status) async {
    try {
      await _repository.updateStatus(id, status);
      await fetchOrderDetail(id);
      await fetchOrders(page: _meta.currentPage);
      return true;
    } catch (e) {
      _errorMessage = e.toString().replaceAll('Exception: ', '');
      notifyListeners();
      return false;
    }
  }

  void clearSelectedOrder() {
    _selectedOrder = null;
    notifyListeners();
  }
}
