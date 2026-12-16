# MageSuite_BrandManagement

## Overview

- Module: `MageSuite_BrandManagement`
- Namespace: `MageSuite\BrandManagement`
- Package: `creativestyle/magesuite-brand-management` (this file describes branch `1.x`; a `2.x` line exists, see `MageSuite\ContentConstructorAdmin\Model\ConfigurationProvider\Brand`)
- GitLab repo: `magesuite/brand-management`
- Project: reusable MageSuite module
- Depends on (`etc/module.xml` sequence):
  - `Magento_Catalog`: product `brand` attribute, EAV resource/collection base classes
  - `Magento_Checkout`: minicart / order summary plugins
  - `Magento_Search`, `Smile_ElasticsuiteCore`, `Smile_ElasticsuiteCatalog`, `Smile_ElasticsuiteInstantSearch`: brand search index, autocomplete, layered navigation on brand page
  - `MageSuite_Frontend`, `MageSuite_ProductTile`: tile brand fragment (`product_tile.xml`)
  - Used without a sequence entry: `MageSuite_ContentConstructorFrontend`, `MageSuite_ContentConstructorAdmin`, `MageSuite_ThemeHelpers`, `Magento_Sitemap`, `Magento_Cms`, `Magento_CatalogSearch`, `Magento_LayeredNavigation`, `Smile_ElasticsuiteSwatches`, `Magento_Wishlist`
- Admin config: tab MageSuite, section `brand_management` (groups `general`, `brand_visibility`, `sitemap`, `brands_overview_page_seo`); group `brand_autocomplete` added to Elasticsuite's `smile_elasticsuite_autocomplete_settings`
- ACL: `MageSuite_BrandManagement::Brands` (config section) with children `::create_brands`, `::list_brands`, `::update_brands`, `::delete_brands` (admin controllers and REST)
- Admin menu: Catalog > Inventory > Brands (`brands/grid/index`)
- Config reader: `Helper/Configuration.php`, sitemap settings in `Helper/Sitemap.php`

## Summary

Adds a store-scoped EAV entity "brand" (name, URL key, icons, descriptions, SEO meta, safety regulations, Content Constructor content, group identifier) managed in the admin and over REST, and links it to products through the multiselect product attribute `brand`. On the frontend it serves a brands overview page and one page per brand (product list with Elasticsuite layered navigation and Content Constructor content) under a configurable route, and adds brand pages to the XML sitemap. Brands are indexed into their own Elasticsuite index for search autocomplete and a "Brands" tab on the search results page. It can also show the brand name on PDP, product tiles, cart, minicart, checkout summary and the product search flyout, and the brand's safety regulations among PDP attributes.

## Features

### 1. Brand entity and storage

- Entry: `Model/Brands.php` (entity type `brands`, `_eventPrefix` `brand`, cache tag `brand`), `Model/ResourceModel/Brands.php`, `Model/BrandsRepository.php`
- DB: `brands_entity` (only `entity_id`) + `brands_entity_int|text|varchar` (EAV values per `store_id`); there is no `decimal`/`datetime` table
- DB: product attribute `brand` (multiselect, `varchar`, comma-separated brand IDs, source `Model/Source/BrandList.php`), created by legacy `Setup/UpgradeData.php`; brand EAV attributes from `Setup/BrandsSetup.php` + `Setup/Patch/Data/*`
- Logic:
  - `BrandsRepository::save()` does not use the EAV resource save for values: it creates the entity row if new, then writes every data key that is an attribute to the brand's own `store_id` (`updateAttribute`)
  - Attributes listed in the `brandAttributes` DI argument (`etc/di.xml`) but absent from the data are deleted for that store: this is how "Use Default Value" works
  - `save()` calls `$brand->afterSave()` explicitly: this fires `brand_save_after` (reindex observer), cleans the `brand` cache tag (also drops `BrandList` option cache `brand_options_store_<id>`), and triggers plugins of other modules
  - Delete (`ResourceModel\Brands::_afterDelete`) strips the brand ID from every product's `brand` value with raw SQL
- Gotchas:
  - A new brand attribute that should support "Use Default Value" must be added to `brandAttributes` in `etc/di.xml`; `hide_headline` is not listed
  - Attribute `global` scope flags are ignored by the custom save: values are always written to the brand's current store
  - `getById()` returns `null` instead of throwing; its in-memory cache is used only for a non-zero store ID
  - `MageSuite\ContentConstructorAdmin` plugs `afterAfterSave` on `BrandsInterface` and observes `brand_prepare_save`; `MageSuite\SeoHreflang`, `MageSuite\InstantProductFinder` and `customization-toys4fun` use brand classes too

### 2. Admin grid and edit form

- Entry: `Controller/Adminhtml/Grid/Index.php` (legacy widget grid, `view/adminhtml/layout/brands_grid_index.xml`, renderers in `Block/Adminhtml/Brands/Grid/Renderer/`), `Controller/Adminhtml/Brand/{Newbrand,Edit,Save,Upload,Delete}.php`, UI form `view/adminhtml/ui_component/brands_edit_form.xml` with `Model/Brands/DataProvider.php`
- Logic:
  - `Save` (POST) resource depends on `entity_id`: `::create_brands` for new, `::update_brands` for existing; `Edit`/`Newbrand` require `::create_brands`, `Upload` `::update_brands`, `Delete` `::delete_brands`
  - Store view switcher on the edit page; on a store view `Model/Brands/Processor/Save::matchParams()` keeps only fields whose `use_config` checkbox is `'false'`, the rest is removed from the store scope (feature 1)
  - `DataProvider::getMeta()` hides the `use_config.*` checkboxes on the default scope via a hard-coded group list
  - `Validator/BrandParams.php`: `brand_name` and `brand_url_key` required; `Save::validateParameters()` rejects a name or URL key already used in the same store
  - URL key is transliterated unless it is an external URL or starts with `/`
  - Icons are uploaded to `pub/media/brands/` by `Model/Brands/Processor/Upload.php` (reads request files `brand_icon` / `brand_additional_icon`); only `Upload::ALLOWED_EXTENSIONS` (jpg, jpeg, gif, png, svg) are accepted, SVG content is not sanitised
- Gotchas:
  - `Edit` registers the brand in the registry as `brand`; `MageSuite\ContentConstructorAdmin\Model\ConfigurationProvider\Brand` reads it for module versions below 2.0.0
  - `Delete` is a GET action called through `deleteConfirm()` without POST data
  - The `layout_update_xml` field was removed from the form meta (MGS-5883), but the attribute is still applied on the brand page (feature 3)
  - `Test/Unit/Model/Brands/DataProviderTest.php` checks that every group in `getMeta()` exists in the form XML: update both together

### 3. Frontend routing and brand pages (TOYS-1720, TOYS-1587)

- Entry: `Controller/Router.php` (frontend `RouterList`, sortOrder 21, `etc/frontend/di.xml`), `Controller/Index/All.php` (overview), `Controller/Index/Index.php` (brand page), layouts `brands_index_all.xml`, `brands_index_index.xml`
- Config: `brand_management/general/route_to_brand`, default `brands`; `brand_management/brands_overview_page_seo/meta_title|meta_description|meta_robots`, no defaults
- Logic:
  - `/<route>` goes to `brands/index/all`, `/<route>/<url_key>` to `brands/index/index` with param `brand`; disabled or unknown brand redirects to `noroute`
  - Brand page replaces the `brand` param with the brand name, registers `current_brand`, applies `layout_update_xml`, sets meta robots/title/description, dispatches `brand_controller_index_index` and adds Content Constructor content (`MageSuite\ContentConstructorFrontend\Service\LayoutContentUpdateService`)
  - Product list is a CatalogSearch result (`Block/Result.php`, page title "Brand: <name>") with a custom Elasticsuite filter list (`brandFilterList` virtual type, `Block/Navigation.php`, `Block/Navigation/State.php`); the `brand` filter is hidden from facets and active filters
  - Filter item URLs are rebuilt onto `/<route>/<url_key>` by `Model/Layer/Filter/Item.php` and `Item/Category.php`
  - `hide_headline` brand attribute hides the headline through `ViewModel/Category/Headline.php` and `templates/category/headline.phtml` (overrides `category.page.headline` from `MageSuite_ThemeHelpers`)
- Gotchas:
  - Router sortOrder 21 runs after the URL rewrite router (20) and before standard (30); a URL rewrite with the same prefix wins
  - `Plugin/Framework/UrlInterface/CanonicalUrlFix.php` is a global `afterGetUrl` plugin (`etc/di.xml`, sortOrder 10): it runs on every URL built in every area and rewrites `brands/index/all` and `brands/index/index/brand/<name>` to the configured route; route parameters after the brand name (filters, sorting, paging) are moved into the query string, current query values win, and `_query` keys set to `null` are dropped (MGS-5910)
  - `Plugin/Framework/View/Page/Config/Renderer/AddBrandMetaTitle.php` (frontend, no sortOrder) replaces the `<title>` tag instead of the page title, so the H1 keeps the brand name
  - The theme (`theme-creativeshop/src/MageSuite_BrandManagement/`) overrides `all.phtml` and `brands_index_all.xml`

### 4. Brand URL resolution

- Entry: `Model/Brands::getBrandUrl()`, `Model/UrlVerifier.php`
- Logic:
  - URL key starting with `http(s)://` or `ftp(s)://`: used as is (external link)
  - URL key starting with `/`: store base URL + key (link to any page)
  - otherwise: store base URL + route + `/` + key; with a `$store` argument the store's own raw URL key and route are used
- Gotchas:
  - `Model/StoreSwitcher/BrandUrlSwitcher.php` (global `StoreSwitcher` item) swaps the route prefix when stores use different routes; it does not translate the URL key

### 5. Elasticsuite brand search, autocomplete and search results tab (MGS-5518, MOV-83, IPET-3293)

- Entry: indexer `elasticsuite_brand_fulltext` (`etc/indexer.xml`, `etc/mview.xml`, `Model/Brands/Indexer/Fulltext.php`, `Model/ResourceModel/Brands/Indexer/Fulltext.php`), index `brand_index` (`etc/elasticsuite_indices.xml`), request `brand_search_container`, collection `Model/ResourceModel/Brands/Fulltext/Collection.php`
- Entry: `Model/Autocomplete/Brand/DataProvider.php` registered as item `70` of `Magento\Search\Model\Autocomplete` (`etc/frontend/di.xml`); renderers in `default.xml`, `web/template/autocomplete/brand.html`, `react_source/`
- Entry: `Block/Search/Suggest.php` + `templates/search/suggest.phtml` on `catalogsearch_result_index`, plus a `brands` area for `catalogsearch.results.switcher`
- Config: `smile_elasticsuite_autocomplete_settings/brand_autocomplete/max_size`, default `5` (0 disables autocomplete); `brand_management/brand_visibility/search_max_result`, default `5` (0 hides the results tab)
- DB: attributes `is_searchable` (default 1, patch sets 1 for all existing brands)
- Logic:
  - Only brands with `enabled = 1` and `is_searchable = 1` (store value, falling back to default) are indexed; fields `brand_name`, `short_description`, `full_description`, `meta_title`, `meta_description`
  - `Observer/ReindexBrandAfterSave.php` (global `brand_save_after`) reindexes the row when the indexer is not scheduled
- Gotchas:
  - Nothing reindexes on delete in "Update on Save" mode; the deleted brand stays in `brand_index` until a full or scheduled reindex
  - Autocomplete merges suggested search terms with the query text

### 6. Brand display on PDP, tiles, cart, minicart, checkout and flyout (FR-149)

- Entry: `templates/product/brand.phtml` with `ViewModel/BrandRenderer.php` in `catalog_product_view.xml`, `product_tile.xml`, `checkout_cart_index.xml` (one block per cart item renderer type)
- Entry (frontend plugins, no sortOrder): `Plugin/Checkout/CustomerData/AddBrandToCustomerData.php` (`afterGetItemData`, `product_brand`), `Plugin/Checkout/Model/AddBrandToDefaultConfigProvider.php` (`afterGetConfig`), `Plugin/Smile/ElasticsuiteCatalog/Model/Autocomplete/Product/ItemFactory/AddBrandNameToSearchFlyout.php` (`afterCreate`, reads `option_text_brand` from the ES document)
- Config: `brand_management/brand_visibility/pdp|tile|cart|minicart|order_summary|search_autocomplete`, all default `0`
- Logic:
  - Layout argument `display_brand_image` (default `false`) shows the first brand's icon instead of its name
  - `etc/catalog_attributes.xml` adds `brand` to `quote_item` attributes so cart products carry it
- Gotchas:
  - `Helper/Configuration::getConfig()` memoises the `brand_visibility` group for the current store and ignores any store argument

### 7. Safety regulations on PDP (FR-493)

- Entry: `Plugin/Magento/Catalog/Block/Product/View/Attributes/AddSafetyRegulationsBrandAttributeToProductAttributes.php` (`afterGetAdditionalData`, frontend, sortOrder 100); `Ui/Component/Form/Field/SafetyRegulations.php` (admin field switches to WYSIWYG)
- Config: `brand_management/general/show_safety_regulations`, default `0`; `brand_management/general/wysiwyg_safety_regulations` (default scope only), no default
- DB: brand attribute `safety_regulations` (text, store scope)
- Logic:
  - Loads the brand by `$product->getBrand()` and adds its `safety_regulations` to the PDP attributes table; `nl2br()` when WYSIWYG is off
- Gotchas:
  - `getBrand()` is the raw multiselect value; for a product with several brands the comma list is passed to `getById()` as is
  - `Plugin/Magento/Catalog/Model/ResourceModel/Eav/Attribute/EnableWysiwygForSafetyRegulations.php` (frontend, sortOrder 100) has a broken guard (`!$code === CODE` is always false): when the WYSIWYG config is on, `getIsWysiwygEnabled()` and `getIsHtmlAllowedOnFront()` return 1 for every catalog attribute on the frontend

### 8. Brand group identifier body class (IPET-1565)

- Entry: `Observer/AddBrandGroupIdentifierToBody.php` (frontend `controller_front_send_response_before`, `shared="false"`)
- DB: brand attribute `brand_group_identifier` (varchar)
- Logic:
  - On a brand page, appends the identifier after every occurrence of `brands-index-index` in the response HTML (string replace on the whole body, not only the `<body>` class)

### 9. XML sitemap

- Entry: `Model/ItemProvider/BrandLinks.php` added to `Magento\Sitemap\Model\ItemProvider\Composite` (global)
- Config: `brand_management/sitemap/enabled` default `1`, `priority` default `0.5`, `changefreq` default `daily`
- Logic:
  - Adds `/<route>` and `/<route>/<url_key>` for enabled brands whose URL key does not start with `/`
- Gotchas:
  - External URL keys (`http...`) are not filtered and end up as `/<route>/http...`

### 10. REST API

- Entry: `etc/webapi.xml`: `POST /V1/brands` (`create`), `GET /V1/brands` (`getAllBrands`), `PUT /V1/brands` (`update`), `DELETE /V1/brands/:id` (`deleteById`), each with its own ACL resource
- Logic:
  - Icons are sent base64 in `brand_icon_encoded_data` / `brand_additional_icon_encoded_data` (`Api/Data/BrandImagesInterface`) and saved through `Processor/Upload::processUpload()`; the file extension comes from the validated image MIME type (jpg, gif, png), not from the sent file name
  - API saves set `is_api = true`, which skips the `use_config` filtering: all sent data is written to the store from the request's store code
  - `update()` loads the brand in the current store and merges the sent data before saving
- Gotchas:
  - `create()` wraps every error in "Could not save brand." and drops the inner message from the text (it stays as the previous exception)

## Dead code

- `Plugin/ProductBrandObject.php`: frontend `around` plugin on `Magento\Catalog\Model\Product::getData` (sortOrder 1) that runs on every product `getData()` call but only acts for key `brand_info`; no caller of `brand_info` found in `vendor/creativestyle`, `app/code` or `app/design`
- `Model/ResourceModel/Brands/Attribute/Collection.php`: refers to non-existent table `brands_eav_attribute_website`; no caller found
- `Ui/DataProvider/Brand/Form/Modifier.php` (no-op), `Api/Data/BrandsSearchResultInterface.php`, `Block/View.php`, `Helper/Brand::prepareBrandUrlKey()`: no caller or registration found
- `view/frontend/templates/product/list/toolbar.phtml`: the brand page toolbar block uses `product/list/toolbar.phtml` without module prefix, which resolves to `Magento_Catalog`; no reference to `MageSuite_BrandManagement::product/list/toolbar.phtml` found
- `Test/Integration/_files/brand_migration*.php`: fixtures of the removed migration test (MGS-5749), unused
- Checked by grep for FQCNs and template paths in PHP, XML, PHTML, JS of `vendor/creativestyle` and `app/code`; another project may still use them

## Known inaccuracies

- `etc/changelog.xml` stops at 1.9.30 (NAP-263); later changes are only in git history, and its `url` points to GitHub, not the GitLab repo
- `system.xml` comment for `route_to_brand` says "makes the blog accessible"
- `Block/Adminhtml/Brands/Grid.php` header text is "Posts"
- `hide_headline_group` is missing from `DataProvider::getMeta()`, so its "Use Default Value" checkbox (default checked, disables the field) is shown on the default scope too
- `BrandsRepositoryInterface::deleteById()` declares `bool`, the implementation returns nothing
- `README.md` only links to a Confluence page

## Tests

- Integration tests in `Test/Integration/` cover: admin save (default and store scope, with/without `use_config`), upload, router and changed route, brand page and filters, pager URLs, overview page meta tags, `All` block grouping, sitemap links, resource save/delete (including clearing product `brand` values), group identifier body class
- Unit test `Test/Unit/Model/Brands/DataProviderTest.php`: form meta references only existing containers
- Unit test `Test/Unit/Plugin/Framework/UrlInterface/CanonicalUrlFixTest.php`: canonical brand URLs with filters, sorting, escaping and removed filters
- Not covered: REST API, search index / autocomplete / results tab, checkout and minicart plugins, safety regulations plugins, store switcher
- Tests use docblock annotations (`@magentoDataFixture`, `@magentoAppArea`), not PHP attributes
- Run: `vendor/bin/phing tests:integration -Dfolder=vendor/creativestyle/magesuite-brand-management/Test/Integration/` (see `mgs-cli` skill)
