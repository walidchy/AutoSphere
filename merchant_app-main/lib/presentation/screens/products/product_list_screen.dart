import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../../data/models/product_model.dart';
import '../../../domain/providers/product_provider.dart';
import '../../widgets/modern_ui.dart';
import 'product_editor_screen.dart';

class ProductListScreen extends StatefulWidget {
  const ProductListScreen({super.key});

  @override
  State<ProductListScreen> createState() => _ProductListScreenState();
}

class _ProductListScreenState extends State<ProductListScreen> {
  final _searchController = TextEditingController();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      context.read<ProductProvider>().loadInitial();
    });
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _openEditor({ProductModel? product}) async {
    final provider = context.read<ProductProvider>();
    final saved = await Navigator.push<bool>(
      context,
      MaterialPageRoute(
        builder: (_) => ProductEditorScreen(
          product: product,
          categories: provider.categories,
        ),
      ),
    );

    if (saved == true && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            product == null ? 'Product created' : 'Product updated',
          ),
        ),
      );
    }
  }

  Future<void> _confirmDelete(ProductModel product) async {
    final provider = context.read<ProductProvider>();
    final confirmed =
        await showDialog<bool>(
          context: context,
          builder: (context) => AlertDialog(
            title: const Text('Delete product'),
            content: Text('Delete "${product.name}" from your catalog?'),
            actions: [
              TextButton(
                onPressed: () => Navigator.pop(context, false),
                child: const Text('Cancel'),
              ),
              ElevatedButton(
                onPressed: () => Navigator.pop(context, true),
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppPalette.danger,
                ),
                child: const Text('Delete'),
              ),
            ],
          ),
        ) ??
        false;

    if (!confirmed || !mounted) {
      return;
    }

    final success = await provider.deleteProduct(product.id);
    if (!mounted) {
      return;
    }

    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          success
              ? 'Product deleted'
              : (provider.errorMessage ?? 'Failed to delete product'),
        ),
        backgroundColor: success ? null : AppPalette.danger,
      ),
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
        title: const Text('Products'),
        actions: [
          IconButton(
            onPressed: () => _openEditor(),
            icon: const Icon(Icons.add_circle_outline),
          ),
          IconButton(
            onPressed: () =>
                provider.fetchProducts(page: provider.meta.currentPage),
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: PageBackdrop(
        child: RefreshIndicator(
          onRefresh: () =>
              provider.fetchProducts(page: provider.meta.currentPage),
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 100),
            children: [
              AnimatedReveal(
                child: PremiumCard(
                  child: Column(
                    children: [
                      TextField(
                        controller: _searchController,
                        textInputAction: TextInputAction.search,
                        onSubmitted: provider.setSearchQuery,
                        decoration: InputDecoration(
                          hintText: 'Search products...',
                          prefixIcon: const Icon(Icons.search),
                          suffixIcon: _searchController.text.isNotEmpty
                              ? IconButton(
                                  icon: const Icon(Icons.clear),
                                  onPressed: () {
                                    _searchController.clear();
                                    provider.setSearchQuery('');
                                    setState(() {});
                                  },
                                )
                              : null,
                        ),
                        onChanged: (_) => setState(() {}),
                      ),
                      const SizedBox(height: 12),
                      SizedBox(
                        height: 42,
                        child: ListView(
                          scrollDirection: Axis.horizontal,
                          children: [
                            Padding(
                              padding: const EdgeInsets.only(right: 8),
                              child: ChoiceChip(
                                label: const Text('All'),
                                selected: provider.selectedCategoryId == null,
                                onSelected: (_) => provider.setCategory(null),
                              ),
                            ),
                            ...provider.categories.map(
                              (category) => Padding(
                                padding: const EdgeInsets.only(right: 8),
                                child: ChoiceChip(
                                  label: Text(category.name),
                                  selected:
                                      provider.selectedCategoryId ==
                                      category.id,
                                  onSelected: (_) =>
                                      provider.setCategory(category.id),
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 12),
              AnimatedReveal(
                delay: const Duration(milliseconds: 70),
                child: Row(
                  children: [
                    AppPill(
                      label: '${provider.meta.total} total',
                      icon: Icons.inventory_2_outlined,
                      background: AppPalette.primarySoft,
                      foreground: AppPalette.primary,
                    ),
                    const SizedBox(width: 8),
                    AppPill(
                      label: provider.selectedCategoryId == null
                          ? 'All categories'
                          : 'Filtered',
                      icon: Icons.filter_alt_outlined,
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 16),
              if (provider.errorMessage != null)
                PremiumCard(
                  color: AppPalette.dangerSoft,
                  child: Row(
                    children: [
                      const Icon(Icons.error_outline, color: AppPalette.danger),
                      const SizedBox(width: 8),
                      Expanded(child: Text(provider.errorMessage!)),
                    ],
                  ),
                ),
              if (provider.isLoading && provider.products.isEmpty)
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 40),
                  child: Center(child: CircularProgressIndicator()),
                )
              else if (provider.products.isEmpty)
                const EmptyStateCard(
                  icon: Icons.inventory_2_outlined,
                  title: 'No products found',
                  subtitle:
                      'Create your first product or change the active filters.',
                )
              else ...[
                ...provider.products.asMap().entries.map(
                  (entry) => AnimatedReveal(
                    delay: Duration(
                      milliseconds:
                          110 + ((entry.key > 6 ? 6 : entry.key) * 35),
                    ),
                    child: Padding(
                      padding: const EdgeInsets.only(bottom: 12),
                      child: _ProductCard(
                        product: entry.value,
                        onEdit: () => _openEditor(product: entry.value),
                        onDelete: () => _confirmDelete(entry.value),
                      ),
                    ),
                  ),
                ),
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: provider.meta.currentPage > 1
                            ? () => provider.fetchProducts(
                                page: provider.meta.currentPage - 1,
                              )
                            : null,
                        icon: const Icon(Icons.chevron_left),
                        label: const Text('Previous'),
                      ),
                    ),
                    Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 12),
                      child: Text(
                        '${provider.meta.currentPage} / ${provider.meta.lastPage}',
                      ),
                    ),
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed:
                            provider.meta.currentPage < provider.meta.lastPage
                            ? () => provider.fetchProducts(
                                page: provider.meta.currentPage + 1,
                              )
                            : null,
                        icon: const Icon(Icons.chevron_right),
                        label: const Text('Next'),
                      ),
                    ),
                  ],
                ),
              ],
            ],
          ),
        ),
      ),
      floatingActionButton: FloatingActionButton.extended(
        backgroundColor: AppPalette.primary,
        foregroundColor: Colors.white,
        onPressed: () => _openEditor(),
        icon: const Icon(Icons.add),
        label: const Text('New Product'),
      ),
    );
  }
}

class _ProductCard extends StatelessWidget {
  final ProductModel product;
  final VoidCallback onEdit;
  final VoidCallback onDelete;

  const _ProductCard({
    required this.product,
    required this.onEdit,
    required this.onDelete,
  });

  @override
  Widget build(BuildContext context) {
    final provider = context.read<ProductProvider>();

    return PremiumCard(
      borderColor: product.isAvailable
          ? AppPalette.primary.withValues(alpha: 0.12)
          : AppPalette.danger.withValues(alpha: 0.18),
      gradient: LinearGradient(
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
        colors: [
          AppPalette.surface,
          product.isAvailable
              ? AppPalette.primarySoft.withValues(alpha: 0.46)
              : AppPalette.dangerSoft,
        ],
      ),
      child: Row(
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(16),
            child: product.imageUrl != null
                ? CachedNetworkImage(
                    imageUrl: product.imageUrl!,
                    width: 76,
                    height: 76,
                    fit: BoxFit.cover,
                    placeholder: (context, url) => Container(
                      width: 76,
                      height: 76,
                      color: AppPalette.primarySoft,
                    ),
                    errorWidget: (context, url, error) => Container(
                      width: 76,
                      height: 76,
                      color: AppPalette.primarySoft,
                      child: const Icon(
                        Icons.image_not_supported_outlined,
                        color: AppPalette.primary,
                      ),
                    ),
                  )
                : Container(
                    width: 76,
                    height: 76,
                    color: AppPalette.primarySoft,
                    child: const Icon(
                      Icons.image_outlined,
                      color: AppPalette.primary,
                    ),
                  ),
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        product.name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          fontWeight: FontWeight.w900,
                          fontSize: 16,
                        ),
                      ),
                    ),
                    PopupMenuButton<String>(
                      onSelected: (value) {
                        if (value == 'edit') {
                          onEdit();
                        }
                        if (value == 'delete') {
                          onDelete();
                        }
                      },
                      itemBuilder: (_) => const [
                        PopupMenuItem(value: 'edit', child: Text('Edit')),
                        PopupMenuItem(value: 'delete', child: Text('Delete')),
                      ],
                    ),
                  ],
                ),
                Text(
                  '${product.price.toStringAsFixed(2)} MAD',
                  style: const TextStyle(
                    fontWeight: FontWeight.w800,
                    color: AppPalette.primary,
                  ),
                ),
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    AppPill(label: 'Qty ${product.quantity}'),
                    AppPill(
                      label: product.trackStock ? 'Stock tracked' : 'No stock',
                    ),
                    if (product.isFeatured)
                      const AppPill(
                        label: 'Featured',
                        background: AppPalette.warningSoft,
                        foreground: AppPalette.warning,
                      ),
                  ],
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    Text(
                      product.isAvailable ? 'Available' : 'Hidden',
                      style: TextStyle(
                        color: product.isAvailable
                            ? AppPalette.success
                            : AppPalette.danger,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    const Spacer(),
                    Switch.adaptive(
                      value: product.isAvailable,
                      onChanged: (_) => provider.toggleAvailability(product.id),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
