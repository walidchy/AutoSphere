import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../../data/models/category_model.dart';
import '../../data/models/pagination_meta.dart';
import '../../data/models/product_model.dart';
import '../../data/repositories/product_repository.dart';

class ProductProvider extends ChangeNotifier {
  final ProductRepository _repository;

  List<ProductModel> _products = [];
  List<CategoryModel> _categories = [];
  PaginationMeta _meta = PaginationMeta.empty;
  bool _isLoading = false;
  bool _isSaving = false;
  String? _errorMessage;
  String _searchQuery = '';
  int? _selectedCategoryId;

  ProductProvider(this._repository);

  List<ProductModel> get products => _products;
  List<CategoryModel> get categories => _categories;
  PaginationMeta get meta => _meta;
  bool get isLoading => _isLoading;
  bool get isSaving => _isSaving;
  String? get errorMessage => _errorMessage;
  String get searchQuery => _searchQuery;
  int? get selectedCategoryId => _selectedCategoryId;

  Future<void> loadInitial() async {
    _errorMessage = null;
    await Future.wait([
      fetchCategories(),
      fetchProducts(page: 1),
    ]);
  }

  Future<void> fetchCategories() async {
    try {
      _categories = await _repository.fetchCategories();
      notifyListeners();
    } catch (e) {
      _errorMessage = e.toString().replaceAll('Exception: ', '');
      notifyListeners();
    }
  }

  Future<void> fetchProducts({int? page}) async {
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final response = await _repository.fetchProducts(
        page: page ?? _meta.currentPage,
        search: _searchQuery,
        categoryId: _selectedCategoryId,
      );
      _products = response.items;
      _meta = response.meta;
    } catch (e) {
      _errorMessage = e.toString().replaceAll('Exception: ', '');
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<void> setSearchQuery(String value) async {
    _searchQuery = value;
    await fetchProducts(page: 1);
  }

  Future<void> setCategory(int? categoryId) async {
    _selectedCategoryId = categoryId;
    await fetchProducts(page: 1);
  }

  Future<bool> saveProduct({
    ProductModel? existing,
    required String name,
    required String description,
    required double price,
    required int quantity,
    required bool isAvailable,
    required bool isFeatured,
    required bool trackStock,
    int? categoryId,
    XFile? imageFile,
  }) async {
    _isSaving = true;
    _errorMessage = null;
    notifyListeners();

    final payload = {
      'name': name,
      'description': description,
      'price': price.toStringAsFixed(2),
      'quantity': quantity,
      'is_available': isAvailable,
      'is_featured': isFeatured,
      'track_stock': trackStock,
      'category_id': categoryId,
    };

    try {
      if (existing == null) {
        final created = await _repository.createProduct(
          payload: payload,
          imageFile: imageFile,
        );
        if (_meta.currentPage == 1) {
          _products = [created, ..._products];
        }
      } else {
        final updated = await _repository.updateProduct(
          id: existing.id,
          payload: payload,
          imageFile: imageFile,
        );
        final index = _products.indexWhere((p) => p.id == existing.id);
        if (index != -1) {
          _products[index] = updated;
        }
      }

      await fetchProducts(page: _meta.currentPage);
      return true;
    } catch (e) {
      _errorMessage = e.toString().replaceAll('Exception: ', '');
      notifyListeners();
      return false;
    } finally {
      _isSaving = false;
      notifyListeners();
    }
  }

  Future<bool> deleteProduct(int id) async {
    _errorMessage = null;
    notifyListeners();

    try {
      await _repository.deleteProduct(id);
      await fetchProducts(page: _meta.currentPage);
      return true;
    } catch (e) {
      _errorMessage = e.toString().replaceAll('Exception: ', '');
      notifyListeners();
      return false;
    }
  }

  Future<bool> toggleAvailability(int id) async {
    try {
      final updated = await _repository.toggleAvailability(id);
      final index = _products.indexWhere((p) => p.id == id);
      if (index != -1) {
        _products[index] = updated;
        notifyListeners();
      }
      return true;
    } catch (e) {
      _errorMessage = e.toString().replaceAll('Exception: ', '');
      notifyListeners();
      return false;
    }
  }
}
