import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';

import '../../../data/models/category_model.dart';
import '../../../data/models/product_model.dart';
import '../../../domain/providers/product_provider.dart';
import '../../widgets/modern_ui.dart';

class ProductEditorScreen extends StatefulWidget {
  final ProductModel? product;
  final List<CategoryModel> categories;

  const ProductEditorScreen({
    super.key,
    this.product,
    required this.categories,
  });

  @override
  State<ProductEditorScreen> createState() => _ProductEditorScreenState();
}

class _ProductEditorScreenState extends State<ProductEditorScreen> {
  final _formKey = GlobalKey<FormState>();
  final _nameController = TextEditingController();
  final _descriptionController = TextEditingController();
  final _priceController = TextEditingController();
  final _quantityController = TextEditingController();
  final ImagePicker _picker = ImagePicker();

  XFile? _selectedImage;
  Uint8List? _selectedImageBytes;
  int? _selectedCategoryId;
  bool _isAvailable = true;
  bool _isFeatured = false;
  bool _trackStock = true;

  bool get _isEditing => widget.product != null;

  @override
  void initState() {
    super.initState();
    final product = widget.product;
    if (product != null) {
      _nameController.text = product.name;
      _descriptionController.text = product.description ?? '';
      _priceController.text = product.price.toStringAsFixed(2);
      _quantityController.text = product.quantity.toString();
      _selectedCategoryId = product.categoryId;
      _isAvailable = product.isAvailable;
      _isFeatured = product.isFeatured;
      _trackStock = product.trackStock;
    } else {
      _quantityController.text = '0';
    }
  }

  @override
  void dispose() {
    _nameController.dispose();
    _descriptionController.dispose();
    _priceController.dispose();
    _quantityController.dispose();
    super.dispose();
  }

  Future<void> _pickImage() async {
    final file = await _picker.pickImage(
      source: ImageSource.gallery,
      imageQuality: 85,
      maxWidth: 1800,
    );
    if (file == null) {
      return;
    }

    final bytes = await file.readAsBytes();
    setState(() {
      _selectedImage = file;
      _selectedImageBytes = bytes;
    });
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) {
      return;
    }

    final success = await context.read<ProductProvider>().saveProduct(
      existing: widget.product,
      name: _nameController.text.trim(),
      description: _descriptionController.text.trim(),
      price: double.parse(_priceController.text.trim()),
      quantity: int.parse(_quantityController.text.trim()),
      isAvailable: _isAvailable,
      isFeatured: _isFeatured,
      trackStock: _trackStock,
      categoryId: _selectedCategoryId,
      imageFile: _selectedImage,
    );

    if (!mounted) {
      return;
    }

    if (success) {
      Navigator.pop(context, true);
      return;
    }

    final error =
        context.read<ProductProvider>().errorMessage ??
        'Unable to save product';
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(error), backgroundColor: AppPalette.danger),
    );
  }

  @override
  Widget build(BuildContext context) {
    final provider = context.watch<ProductProvider>();

    return Scaffold(
      backgroundColor: AppPalette.background,
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        title: Text(_isEditing ? 'Edit Product' : 'New Product'),
      ),
      bottomNavigationBar: SafeArea(
        minimum: const EdgeInsets.fromLTRB(16, 8, 16, 16),
        child: PremiumCard(
          padding: const EdgeInsets.all(8),
          child: SizedBox(
            height: 54,
            child: ElevatedButton.icon(
              onPressed: provider.isSaving ? null : _submit,
              icon: provider.isSaving
                  ? const SizedBox(
                      height: 18,
                      width: 18,
                      child: CircularProgressIndicator(
                        strokeWidth: 2,
                        color: Colors.white,
                      ),
                    )
                  : const Icon(Icons.save_outlined),
              label: Text(
                provider.isSaving
                    ? 'Saving...'
                    : (_isEditing ? 'Update Product' : 'Create Product'),
              ),
            ),
          ),
        ),
      ),
      body: PageBackdrop(
        child: SafeArea(
          child: Form(
            key: _formKey,
            child: ListView(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 120),
              children: [
                AnimatedReveal(
                  child: PremiumCard(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const SectionHeader(
                          title: 'Product Media',
                          subtitle: 'Upload a clean featured image',
                        ),
                        const SizedBox(height: 12),
                        _ImagePickerCard(
                          imageUrl: widget.product?.imageUrl,
                          selectedImageBytes: _selectedImageBytes,
                          onPickImage: _pickImage,
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 16),
                AnimatedReveal(
                  delay: const Duration(milliseconds: 80),
                  child: PremiumCard(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const SectionHeader(title: 'Basic Information'),
                        const SizedBox(height: 12),
                        TextFormField(
                          controller: _nameController,
                          textInputAction: TextInputAction.next,
                          decoration: const InputDecoration(
                            labelText: 'Product name',
                            prefixIcon: Icon(Icons.inventory_2_outlined),
                          ),
                          validator: (value) =>
                              value == null || value.trim().isEmpty
                              ? 'Please enter the product name'
                              : null,
                        ),
                        const SizedBox(height: 12),
                        DropdownButtonFormField<int?>(
                          initialValue: _selectedCategoryId,
                          decoration: const InputDecoration(
                            labelText: 'Category',
                            prefixIcon: Icon(Icons.category_outlined),
                          ),
                          items: [
                            const DropdownMenuItem<int?>(
                              value: null,
                              child: Text('No category'),
                            ),
                            ...widget.categories.map(
                              (category) => DropdownMenuItem<int?>(
                                value: category.id,
                                child: Text(category.name),
                              ),
                            ),
                          ],
                          onChanged: (value) =>
                              setState(() => _selectedCategoryId = value),
                        ),
                        const SizedBox(height: 12),
                        TextFormField(
                          controller: _descriptionController,
                          minLines: 3,
                          maxLines: 5,
                          decoration: const InputDecoration(
                            labelText: 'Description',
                            alignLabelWithHint: true,
                            prefixIcon: Icon(Icons.notes_outlined),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 16),
                AnimatedReveal(
                  delay: const Duration(milliseconds: 140),
                  child: PremiumCard(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const SectionHeader(title: 'Pricing & Inventory'),
                        const SizedBox(height: 12),
                        Row(
                          children: [
                            Expanded(
                              child: TextFormField(
                                controller: _priceController,
                                keyboardType:
                                    const TextInputType.numberWithOptions(
                                      decimal: true,
                                    ),
                                decoration: const InputDecoration(
                                  labelText: 'Price',
                                  prefixIcon: Icon(Icons.payments_outlined),
                                ),
                                validator: (value) {
                                  if (value == null || value.trim().isEmpty) {
                                    return 'Required';
                                  }
                                  final price = double.tryParse(value.trim());
                                  if (price == null || price < 0) {
                                    return 'Invalid';
                                  }
                                  return null;
                                },
                              ),
                            ),
                            const SizedBox(width: 12),
                            Expanded(
                              child: TextFormField(
                                controller: _quantityController,
                                keyboardType: TextInputType.number,
                                decoration: const InputDecoration(
                                  labelText: 'Stock qty',
                                  prefixIcon: Icon(Icons.numbers_outlined),
                                ),
                                validator: (value) {
                                  if (value == null || value.trim().isEmpty) {
                                    return 'Required';
                                  }
                                  final quantity = int.tryParse(value.trim());
                                  if (quantity == null || quantity < 0) {
                                    return 'Invalid';
                                  }
                                  return null;
                                },
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 12),
                        SwitchListTile.adaptive(
                          value: _isAvailable,
                          onChanged: (value) =>
                              setState(() => _isAvailable = value),
                          title: const Text('Available for sale'),
                          subtitle: const Text(
                            'Hide product without deleting it.',
                          ),
                          contentPadding: EdgeInsets.zero,
                        ),
                        SwitchListTile.adaptive(
                          value: _trackStock,
                          onChanged: (value) =>
                              setState(() => _trackStock = value),
                          title: const Text('Track stock'),
                          subtitle: const Text(
                            'Use quantity to control availability.',
                          ),
                          contentPadding: EdgeInsets.zero,
                        ),
                        SwitchListTile.adaptive(
                          value: _isFeatured,
                          onChanged: (value) =>
                              setState(() => _isFeatured = value),
                          title: const Text('Featured product'),
                          subtitle: const Text(
                            'Highlight this item in the storefront.',
                          ),
                          contentPadding: EdgeInsets.zero,
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _ImagePickerCard extends StatelessWidget {
  final String? imageUrl;
  final Uint8List? selectedImageBytes;
  final VoidCallback onPickImage;

  const _ImagePickerCard({
    required this.imageUrl,
    required this.selectedImageBytes,
    required this.onPickImage,
  });

  @override
  Widget build(BuildContext context) {
    Widget preview;
    if (selectedImageBytes != null) {
      preview = ClipRRect(
        borderRadius: BorderRadius.circular(18),
        child: Image.memory(
          selectedImageBytes!,
          height: 200,
          width: double.infinity,
          fit: BoxFit.cover,
        ),
      );
    } else if (imageUrl?.isNotEmpty ?? false) {
      preview = ClipRRect(
        borderRadius: BorderRadius.circular(18),
        child: Image.network(
          imageUrl!,
          height: 200,
          width: double.infinity,
          fit: BoxFit.cover,
          errorBuilder: (_, _, _) => _EmptyImagePreview(),
        ),
      );
    } else {
      preview = _EmptyImagePreview();
    }

    return Column(
      children: [
        AnimatedSwitcher(
          duration: AppMotion.medium,
          switchInCurve: AppMotion.curve,
          switchOutCurve: Curves.easeInCubic,
          child: KeyedSubtree(
            key: ValueKey(
              '${selectedImageBytes?.length ?? 0}-${imageUrl ?? ''}',
            ),
            child: preview,
          ),
        ),
        const SizedBox(height: 12),
        OutlinedButton.icon(
          onPressed: onPickImage,
          icon: const Icon(Icons.photo_library_outlined),
          label: const Text('Upload Image'),
        ),
      ],
    );
  }
}

class _EmptyImagePreview extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    return Container(
      height: 200,
      decoration: BoxDecoration(
        color: AppPalette.primarySoft,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: AppPalette.border),
      ),
      child: const Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.image_outlined, size: 44, color: AppPalette.primary),
            SizedBox(height: 10),
            Text('Choose a product image'),
          ],
        ),
      ),
    );
  }
}
