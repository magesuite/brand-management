# MageSuite_BrandManagement

## Overview

- Module: `MageSuite_BrandManagement`
- Namespace: `MageSuite\BrandManagement`
- Package: `creativestyle/magesuite-brand-management`
- GitLab repo: `magesuite/brand-management`
- Project: reusable MageSuite module
- Depends on:
  - `Magento_Catalog`: the brand resource model extends the catalog EAV resource (store-scoped attribute values), product attribute `brand`
  - `Smile_ElasticsuiteCore` / `Smile_ElasticsuiteCatalog`: brand search index, layered navigation on the brand page, autocomplete
  - `Magento_Checkout`, `Magento_Search`, `MageSuite_ProductTile`, `MageSuite_Frontend`: brand name in cart, minicart, autocomplete, product tile
  - `MageSuite_ContentConstructorFrontend` (not in `module.xml` sequence): `Controller/Index/Index.php` and `brands_index_index.xml` teaser blocks
  - `MageSuite_ContentConstructorAdmin` (not in sequence): CC block and assets in the admin brand form
  - `Magento_MediaGallery*`, `Magento_Sitemap`, `Magento_Store` (not in sequence): image upload assets, sitemap provider, store switcher
- Admin config: MageSuite tab, section `brand_management`; group `brand_autocomplete` added to Smile's `smile_elasticsuite_autocomplete_settings`
- ACL: `MageSuite_BrandManagement::Brands` (config) with `::create_brands`, `::list_brands`, `::update_brands`, `::delete_brands`
- Config reader: `Helper/Configuration.php`, `Helper/Sitemap.php`

## Summary

Adds a `brands` EAV entity managed under Catalog > Brands (UI-component grid, form generated from the entity's attribute groups, store-scoped values, image upload into `media/brands`, REST CRUD) and links it to products through the multiselect product attribute `brand`, which stores brand entity IDs. On the storefront it serves a brands overview page and per-brand pages under a configurable route (default `brands`) with Elasticsuite layered navigation, Content Constructor content, SEO meta fields and an optional hidden headline. It shows the brand name (or logo) on PDP, tiles, cart, minicart, order summary and the search flyout, indexes brands in Elasticsuite for search suggestions and autocomplete, and adds brand URLs to the XML sitemap. It also shows a brand's GPSR "Safety Regulations" text in the PDP attribute list.

## Features

### 1. Brand EAV entity and repository (MGS-5543 refactor)

- Entry: `Model/Brands.php`, `Model/ResourceModel/Brands.php`, `Model/BrandsRepository.php` (preferences in `etc/di.xml`)
- DB: `brands_entity`, `brands_entity_int|text|varchar`, `brand_eav_attribute` (`is_global` per attribute; set as `additional_attribute_table` by `Setup/Patch/Data/UpdateBrandEav.php`)
- Logic:
  - entity type `brands`, attribute model `Model/ResourceModel/Eav/Attribute.php`; resource extends `\Magento\Catalog\Model\ResourceModel\AbstractResource` for store-scoped values
  - `_beforeSave`: image attributes (`frontend_input = image`) are reduced from uploader arrays to a media-relative path, default attribute set added, `brand_name` / `brand_url_key` trimmed (MGS-5613, `attributesToTrim` in `di.xml`)
  - validation group `save_brand` (`etc/validation.xml`): `brand_name` and `brand_url_key` required on store 0; `brand_url_key` unique per store (`ValidatorRules/*`)
  - `_afterDelete` removes the deleted brand ID from every product's `brand` value (FIND_IN_SET update on the attribute backend table)
  - `getBrandUrl()`: an external URL key is returned as is, a key starting with `/` is relative to the store base URL, otherwise `<base>/<route_to_brand>/<url_key>`
- Gotchas:
  - `brand_url_key` lookups (`getBrandByUrlKey()`) only match values stored for the given store; uniqueness is not checked across stores
  - `Model/ResourceModel/Eav/Attribute.php` `isScope*()` methods look unused but are called by catalog code (PROS-326 fatal on save)
  - `AttributeCache` `unsupportedTypes` excludes `brands` (`etc/di.xml`)
  - legacy `Setup/UpgradeData.php` still creates the entity (`Setup/BrandsSetup.php`) and the product attribute; data patches build on it

### 2. Product attribute `brand`

- DB: product EAV attribute `brand`, varchar multiselect, backend `ArrayBackend`, source `Model/Source/BrandList.php` (created in `Setup/UpgradeData.php`)
- Logic:
  - values are brand `entity_id`s, comma separated; option labels are brand names per store
  - `BrandList` caches options per store under `brand_options_store_<id>`, tag `brand`; an empty result is not cached (TT-1232)
  - `Plugin/Magento/Catalog/Model/Product/ProductBrandObject.php` (around `getData`, frontend, sortOrder 1): `$product->getData('brand_info')` returns the brand models
  - `etc/catalog_attributes.xml` adds `brand` to `quote_item` attributes
- Gotchas:
  - several frontend features (`ViewModel/BrandRenderer::getFirstBrand()`, safety regulations) use only the first brand ID
  - other packages read this attribute: `magesuite-seo-hreflang`, `magesuite-content-constructor-frontend` (brand carousel, teasers), theme-creativeshop

### 3. Admin grid and form (MGS-5675, MGS-5897)

- Entry: routes `brands/grid/index`, `brands/brand/edit|save|delete|newImage` (`etc/adminhtml/routes.xml`, `Controller/Adminhtml/*`); menu under Catalog > Inventory
- Logic:
  - grid `brands_grid_index` via `Model/ResourceModel/Brands/Grid/Collection.php`; form `brands_edit_form` with `Ui/DataProvider/Brand/Form/BrandDataProvider.php` and modifier pool (`etc/adminhtml/di.xml`): `Eav` (10), `Image` (20), `AttributeSetId` (1000)
  - `Modifier/Eav.php` builds one fieldset per attribute group of the default attribute set (`GetGroupedAttributes`), so a new brand attribute appears once it is assigned to a group; inputs by `frontend_input` (`InputConfig.php`); `content_constructor` inputs are skipped (rendered by the CC fieldset)
  - store view scope: "use default" checkbox per non-global attribute; `Save` unsets values listed in `use_default`; CC JSON comes from request param `components`
  - `Save` checks `::create_brands` for new and `::update_brands` for existing brands (`_isAllowed()`)
  - image upload (`NewImage`) accepts only `Processor\Upload::ALLOWED_EXTENSIONS` (jpg, jpeg, gif, png, svg; Magento `general/file/protected_extensions`, which blocks svg by default, still applies), stores files in `media/brands` and registers them in the media gallery; `brand_url_key` uses JS `view/adminhtml/web/js/form/element/url-key.js`, importing from `brand_name` only for new brands
- Gotchas:
  - `Delete` and `NewImage` do not implement `HttpPostActionInterface`; the delete button uses `deleteConfirm()` without `data`, i.e. a GET request
  - form layout `brands_brand_edit.xml` loads `MageSuite_ContentConstructorAdmin` assets
  - grid `totalRecords` is counted before filters are applied

### 4. Frontend routing and brand pages

- Entry: `Controller/Router.php` (frontend `RouterList`, sortOrder 21), `Controller/Index/All.php`, `Controller/Index/Index.php`
- Config: `brand_management/general/route_to_brand`, default `brands`
- Logic:
  - `/<route>` forwards to `brands/index/all`, `/<route>/<url_key>` to `brands/index/index` with param `brand`
  - `Index` loads the brand by URL key for the current store; disabled or missing → `noroute`; it registers `current_brand`, resets request param `brand` to the brand name (drives the layered navigation `brand` filter), sets meta robots/description, dispatches `brand_controller_index_index` and adds CC content (`LayoutContentUpdateService`)
  - `brands_index_index.xml` renders a catalogsearch-style result (`Block/Result.php`) with Elasticsuite navigation virtual type `MageSuite\BrandManagement\Block\Navigation\Brand` (`brandFilterList`, frontend `di.xml`); the `brand` filter is hidden from filters and active-filter state
  - `Model/Layer/Filter/Item*.php` rewrite filter, pager and clear URLs back to `/<route>/<url_key>` (MOB-153, FR-216)
  - `Observer/AddBrandGroupIdentifierToBody.php` (`controller_front_send_response_before`, frontend) adds `brand_group_identifier` to the `brands-index-index` body class (IPET-1565)
  - `ViewModel/Category/Headline.php` hides the headline when brand attribute `hide_headline` is set (TOYS-1587)
- Gotchas:
  - the router matches only the first path segment; other modules' URLs starting with the same segment are taken over
  - `Block/All.php` loads all brands with `addAttributeToSelect('*')`; theme-creativeshop overrides `all.phtml`

### 5. SEO: titles, canonical, sitemap, store switcher (LP-1031, IPET-1507)

- Entry: `Plugin/Framework/View/Page/Config/Renderer/AddBrandMetaTitle.php` (after `renderTitle`, frontend), `Plugin/Framework/UrlInterface/CanonicalUrlFix.php` (after `getUrl`, global `etc/di.xml`, sortOrder 10), `Model/ItemProvider/BrandLinks.php` (sitemap `itemProviders`), `Model/StoreSwitcher/BrandUrlSwitcher.php` (`storeSwitchers`)
- Config: `brand_management/brands_overview_page_seo/meta_title|meta_description|meta_robots` (no defaults); `brand_management/sitemap/enabled` `1`, `priority` `0.5`, `changefreq` `daily`
- Logic:
  - brand meta title replaces only `<title>`, not the H1 (see plugin docblock); overview page uses the config meta title
  - `CanonicalUrlFix` rewrites `brands/index/all` and `brands/index/index/brand/<name>` in any generated URL to the configured route; route parameters after the brand name (filters, sorting, paging) are moved into the query string, current query values win, and `_query` keys set to `null` are dropped (MGS-5910)
  - sitemap lists the overview page and enabled brands whose URL key does not start with `/`
  - store switcher replaces the source store's route segment with the target store's
- Gotchas:
  - `CanonicalUrlFix` runs on every `getUrl()` in all areas

### 6. Brand name/logo on PDP, tile, cart, minicart, order summary, flyout

- Entry: layouts `catalog_product_view.xml`, `product_tile.xml`, `checkout_cart_index.xml` with template `product/brand.phtml` + `ViewModel/BrandRenderer.php`; plugins `AddBrandToCustomerData` (after `DefaultItem::getItemData`), `AddBrandToDefaultConfigProvider` (after `getConfig`), `AddBrandNameToSearchFlyout` (after Smile autocomplete `ItemFactory::create`), all frontend, no sortOrder
- Config: `brand_management/brand_visibility/pdp|tile|cart|minicart|order_summary|search_autocomplete`, all default `0`
- Logic:
  - block argument `display_brand_image` shows the first brand's icon instead of the name (FR-149); `false` in this module's layouts, set by themes
  - minicart/summary data key `product_brand`; flyout uses `option_text_brand` from the product document

### 7. Brand search: index, suggestions, autocomplete (IPET-3293)

- Entry: indexer `elasticsuite_brand_fulltext` (`etc/indexer.xml`, `etc/mview.xml`, `Model/Brands/Indexer/Fulltext.php`), index `brand_index` / request `brand_search_container` (`etc/elasticsuite_*.xml`); `Observer/ReindexBrandAfterSave.php` (`brand_save_after`, global); `Block/Search/Suggest.php` on `catalogsearch_result_index`; `Model/Autocomplete/Brand/DataProvider.php` (`Magento\Search\Model\Autocomplete` provider `70`, frontend) with renderer in `default.xml`
- Config: `brand_management/brand_visibility/search_max_result` `5`; `smile_elasticsuite_autocomplete_settings/brand_autocomplete/max_size` `5`
- Logic:
  - indexed: enabled brands with `is_searchable` = 1 (store value, falling back to store 0); fields `brand_name`, descriptions, meta title/description
  - the save observer reindexes the row only when the indexer is not scheduled
  - autocomplete searches the query plus Elasticsuite suggested terms

### 8. Safety regulations (GPSR, TOYS-1529, FR-493)

- Entry: brand attribute `safety_regulations`; `Plugin/Magento/Catalog/Block/Product/View/Attributes/AddSafetyRegulationsBrandAttributeToProductAttributes.php` (after `getAdditionalData`, frontend, sortOrder 100); `Plugin/Magento/Catalog/Model/ResourceModel/Eav/Attribute/EnableWysiwygForSafetyRegulations.php` (frontend, sortOrder 100)
- Config: `brand_management/general/show_safety_regulations` `0`; `wysiwyg_safety_regulations` (default scope only, no default)
- Logic:
  - adds the product's brand safety text to the "More information" attributes; `nl2br()` unless WYSIWYG is on; value is not escaped
- Gotchas:
  - the plugin passes `$product->getBrand()` (string, may be a comma list) to `getById(int)` under `strict_types`; verify it does not throw a TypeError
  - `EnableWysiwygForSafetyRegulations::processResult()` has a precedence bug (`!$code === CONST` is always false), so with the WYSIWYG option on it returns `1` for `is_wysiwyg_enabled` / `is_html_allowed_on_front` of every catalog attribute on the frontend; brand attributes use the module's own attribute model, so the plugin never applies to `safety_regulations`
  - the admin form renders `safety_regulations` as a plain text input; the WYSIWYG form field class is not wired (see Dead code)

### 9. REST API and media gallery sync

- Entry: `etc/webapi.xml` `/V1/brands` POST/GET/PUT, `/V1/brands/:id` DELETE; CLI `magesuite:brand:sync-media-gallery` (`Console/Command/SyncMediaGallery.php` → `Service/SyncMediaGallery.php`)
- Logic:
  - POST/PUT accept base64 images (`Model/Brands/Processor/Upload.php`) saved to `media/brands`; the file extension comes from the validated image MIME type (jpg, gif, png), not from the sent file name; the decoded file is saved with `Magento\Framework\Api\Uploader` (as core `ImageProcessor` does), because the MediaStorage uploader rejects files not sent by HTTP upload (`is_uploaded_file()`)
  - CLI syncs `media/brands` files (jpg, jpeg, gif, png; batches of 100) into `media_gallery_asset`, needed by the admin image preview (`Modifier/Image.php` reads assets by path)
  - `config.xml` adds `brands` to allowed media gallery image folders
- Gotchas:
  - `Setup/Patch/Data/AddBrandsMediaPathToImages.php` prefixed old image values without a directory with `brands/`

## Dead code

- `Ui/Component/Form/Field/SafetyRegulations.php`: no caller found (not in ui_component XML, modifiers or other `vendor/creativestyle` / `app/code` code)
- `Block/View.php`: no caller found in layouts, PHP or templates
- `view/frontend/templates/product/list/toolbar.phtml`: not referenced (the brand page toolbar resolves to `Magento_Catalog::product/list/toolbar.phtml`)
- `BrandsRepository` constructor argument `brandAttributes` and `UniqueFieldsAreUnique::isRequiredFieldMissingInDefaultStore()` are unused; `Brands::get/setLayoutUpdateXml()` remain after attribute `layout_update_xml` was removed (MGS-5749)

## Known inaccuracies

- `module.xml` sequence misses `MageSuite_ContentConstructorFrontend`, `MageSuite_ContentConstructorAdmin`, `Magento_Sitemap`, `Magento_MediaGallery*`, `Magento_Store`, `Smile_ElasticsuiteSwatches` (layout)
- changelog 1.8.2 cites IPET-1694 for "custom brand attributes"; that ticket is a store-scope bug for brand visibility
- changelog has no entries for the 2.x refactor (MGS-5543, MGS-5613, MGS-5675, MGS-5897); 2.1.0 entries have no ticket ID (MGS-5749)
- `system.xml` comment for `route_to_brand` says "blog"

## Tests

- `Test/Integration/`: router and changed route, brand page with filter and pager URLs, overview page and SEO meta tags, admin save (required fields, unique URL key, store scope) and upload, repository CRUD, product option cleanup on delete, sitemap links, body class observer, form modifier groups and URL key import
- `Test/Unit/Plugin/Framework/UrlInterface/CanonicalUrlFixTest.php`: canonical brand URLs with filters, sorting, escaping and removed filters
- `vendor/bin/phing tests:integration -Dfolder=vendor/creativestyle/magesuite-brand-management/Test/Integration/` (run as in `mgs-cli`)
- Not covered: safety regulations, autocomplete/flyout, indexer, store switcher, REST API
