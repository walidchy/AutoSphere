import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../data/models/dashboard_model.dart';
import '../../data/models/merchant_report_model.dart';
import '../../data/repositories/dashboard_repository.dart';

class DashboardProvider extends ChangeNotifier {
  final DashboardRepository _repository;

  DashboardModel? _data;
  MerchantReportModel? _report;
  bool _isLoading = false;
  bool _isReportLoading = false;
  String? _errorMessage;
  int _selectedRangeDays = 30;

  DashboardProvider(this._repository) {
    loadInitial();
  }

  DashboardModel? get data => _data;
  MerchantReportModel? get report => _report;
  bool get isLoading => _isLoading;
  bool get isReportLoading => _isReportLoading;
  String? get errorMessage => _errorMessage;
  int get selectedRangeDays => _selectedRangeDays;

  Future<void> loadInitial() async {
    await Future.wait([
      fetchDashboard(),
      fetchReport(days: _selectedRangeDays),
    ]);
  }

  Future<void> fetchDashboard() async {
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      _data = await _repository.fetchDashboard();
    } catch (e) {
      _errorMessage = e.toString().replaceAll('Exception: ', '');
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<void> fetchReport({int? days}) async {
    if (days != null) {
      _selectedRangeDays = days;
    }

    final toDate = DateTime.now();
    final fromDate = toDate.subtract(Duration(days: _selectedRangeDays - 1));
    final formatter = DateFormat('yyyy-MM-dd');

    _isReportLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      _report = await _repository.fetchReport(
        from: formatter.format(fromDate),
        to: formatter.format(toDate),
      );
    } catch (e) {
      _errorMessage = e.toString().replaceAll('Exception: ', '');
    } finally {
      _isReportLoading = false;
      notifyListeners();
    }
  }

  Future<void> refreshAll() async {
    await Future.wait([
      fetchDashboard(),
      fetchReport(),
    ]);
  }
}
