---
title: Start the grace period of unused theme directories when they become unused
---
# Storefront
* Fixed `Shopware\Storefront\Theme\ScheduledTask\DeleteThemeFilesTaskHandler` deleting an unused theme directory as soon as its files were older than 24 hours, which caused cached pages to reference missing CSS and JS files. An unused directory is now marked with a `.retired` file and only deleted once that marker is at least 24 hours old.
