<script setup lang="ts">
import {
  ArrowDown,
  Box,
  Grid,
  House,
  Management,
  OfficeBuilding,
  ShoppingBag,
  User,
  Wallet,
} from '@element-plus/icons-vue'
import { useRoute } from 'vue-router'

withDefaults(
  defineProps<{
    collapsed?: boolean
  }>(),
  {
    collapsed: false,
  },
)

const route = useRoute()

const emit = defineEmits<{
  (e: 'close'): void
}>()

const handleClick = () => {
  emit('close')
}
</script>

<template>
  <div class="sidebar">
    <div class="sidebar-brand">
      <div class="sidebar-brand__mark">
        <el-icon :size="24"><Box /></el-icon>
      </div>
      <div v-if="!collapsed" class="sidebar-brand__copy">
        <strong>The Gunners</strong>
        <span>Inventory SaaS</span>
      </div>
    </div>

    <el-menu
      :default-active="route.path"
      :collapse="collapsed"
      :collapse-transition="true"
      class="sidebar-menu"
      router
      @select="handleClick"
    >
      <el-menu-item index="/admin" title="Dashboard">
        <el-icon><House /></el-icon>
        <template #title><span class="sidebar-menu__label">Dashboard</span></template>
      </el-menu-item>

      <!-- Users -->
      <el-sub-menu index="users">
        <template #title>
          <el-icon><User /></el-icon>
          <span>Danh mục tài khoản</span>
          <el-icon class="sidebar-menu__submenu-arrow"><ArrowDown /></el-icon>
        </template>
        <el-menu-item index="/admin/users" title="Danh sách tài khoản">
          <el-icon><User /></el-icon>
          <template #title><span class="sidebar-menu__label">Danh sách tài khoản</span></template>
        </el-menu-item>
      </el-sub-menu>

      <!-- Meta Data -->
      <el-sub-menu index="meta">
        <template #title>
          <el-icon><Grid /></el-icon>
          <span>Meta Data</span>
          <el-icon class="sidebar-menu__submenu-arrow"><ArrowDown /></el-icon>
        </template>

        <el-menu-item index="/admin/units" title="Danh mục Đơn vị">
          <el-icon><Wallet /></el-icon>
          <template #title><span class="sidebar-menu__label">Danh mục Đơn vị</span></template>
        </el-menu-item>

        <el-menu-item index="/admin/warehouses" title="Danh mục Kho">
          <el-icon><OfficeBuilding /></el-icon>
          <template #title><span class="sidebar-menu__label">Danh mục Kho</span></template>
        </el-menu-item>

        <el-menu-item index="/admin/categories" title="Danh mục loại phẩm">
          <el-icon><Grid /></el-icon>
          <template #title><span class="sidebar-menu__label">Danh mục loại phẩm</span></template>
        </el-menu-item>

        <el-menu-item index="/admin/products" title="Danh mục sản phẩm">
          <el-icon><ShoppingBag /></el-icon>
          <template #title><span class="sidebar-menu__label">Danh mục sản phẩm</span></template>
        </el-menu-item>

        <el-menu-item index="/admin/customers" title="Danh mục khách hàng (nhận)">
          <el-icon><User /></el-icon>
          <template #title><span class="sidebar-menu__label">Danh mục khách hàng (nhận)</span></template>
        </el-menu-item>

        <el-menu-item index="/admin/suppliers" title="Danh mục khách hàng (nhập)">
          <el-icon><User /></el-icon>
          <template #title><span class="sidebar-menu__label">Danh mục khách hàng (nhập)</span></template>
        </el-menu-item>

        <el-menu-item index="/admin/inventory-openings" title="Tồn đầu kỳ">
          <el-icon><Box /></el-icon>
          <template #title><span class="sidebar-menu__label">Tồn đầu kỳ</span></template>
        </el-menu-item>
      </el-sub-menu>

      <!-- List order -->
      <el-sub-menu index="warehouse-documents">
        <template #title>
          <el-icon><Management /></el-icon>
          <span>Phiếu kho</span>
          <el-icon class="sidebar-menu__submenu-arrow"><ArrowDown /></el-icon>
        </template>
        <el-menu-item
          index="/admin/warehouse-documents"
          title="Danh sách phiếu(Nhập/xuất)"
        >
          <el-icon><Management /></el-icon>
          <template #title><span class="sidebar-menu__label">Danh sách phiếu(Nhập/xuất)</span></template>
        </el-menu-item>
      </el-sub-menu>
    </el-menu>
  </div>
</template>

<style scoped>
.sidebar {
  display: flex;
  flex-direction: column;
  height: 100%;
  min-width: 0;
  overflow-x: hidden;
  background: var(--color-sidebar);
  color: var(--color-sidebar-text);
}

.sidebar-brand {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  min-height: 72px;
  padding: var(--space-4);
  color: var(--color-surface);
}

.sidebar-brand__mark {
  display: grid;
  flex: 0 0 40px;
  width: 40px;
  height: 40px;
  place-items: center;
  border-radius: var(--radius-button);
  background: var(--color-sidebar-active);
}

.sidebar-brand__copy {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.sidebar-brand__copy strong {
  font-size: 15px;
  line-height: 1.2;
  white-space: nowrap;
}

.sidebar-brand__copy span {
  margin-top: 2px;
  color: var(--color-sidebar-text);
  font-size: var(--font-size-caption);
  white-space: nowrap;
}

.sidebar-menu {
  --el-menu-bg-color: transparent;
  --el-menu-text-color: var(--color-sidebar-text);
  --el-menu-hover-bg-color: rgb(255 255 255 / 0.08);
  --el-menu-active-color: var(--color-surface);
  border-right: 0;
  height: 100%;
  min-width: 0;
  overflow-y: auto;
  overflow-x: hidden;
}

.sidebar-menu :deep(.el-menu-item),
.sidebar-menu :deep(.el-sub-menu__title) {
  box-sizing: border-box;
  display: flex;
  height: auto;
  width: calc(100% - (var(--space-2) * 2));
  min-height: 44px;
  min-width: 0;
  max-width: calc(100% - (var(--space-2) * 2));
  margin: 2px var(--space-2);
  border-radius: var(--radius-button);
  padding-top: 10px;
  padding-bottom: 10px;
  white-space: normal;
  line-height: 1.4;
  overflow-wrap: anywhere;
  word-break: break-word;
}

.sidebar-menu :deep(.el-menu-tooltip__trigger) {
  position: static;
  display: flex;
  width: auto;
  min-width: 0;
  min-height: 0;
  flex: 1 1 auto;
  padding: 0;
  white-space: normal;
  overflow-wrap: anywhere;
  word-break: break-word;
}

.sidebar-menu :deep(.el-menu-item > span),
.sidebar-menu :deep(.el-sub-menu__title > span:not(.el-sub-menu__icon-arrow)) {
  display: block;
  min-width: 0;
  flex: 1 1 auto;
  white-space: normal;
  overflow-wrap: anywhere;
  word-break: break-word;
}

.sidebar-menu :deep(.sidebar-menu__label) {
  min-width: 0;
  white-space: normal;
  overflow-wrap: anywhere;
  word-break: break-word;
}

.sidebar-menu :deep(.el-menu-item > .el-icon),
.sidebar-menu :deep(.el-sub-menu__title > .el-icon),
.sidebar-menu :deep(.el-sub-menu__icon-arrow) {
  flex: 0 0 auto;
}

.sidebar-menu :deep(.el-sub-menu__title) {
  position: relative;
  padding-right: 32px;
}

.sidebar-menu :deep(.el-sub-menu__icon-arrow) {
  display: none;
}

.sidebar-menu :deep(.sidebar-menu__submenu-arrow) {
  position: absolute;
  top: 50%;
  right: 12px;
  z-index: 1;
  width: 16px;
  height: 16px;
  margin-top: -8px;
  flex: 0 0 16px;
  transition: transform 0.2s ease;
}

.sidebar-menu :deep(.el-sub-menu.is-opened > .el-sub-menu__title .sidebar-menu__submenu-arrow) {
  transform: rotate(180deg);
}

.sidebar-menu :deep(.el-menu--collapse .sidebar-menu__submenu-arrow) {
  display: none;
}

.sidebar-menu :deep(.el-menu-item.is-active) {
  background: var(--color-sidebar-active);
  font-weight: var(--font-weight-semibold);
}

.sidebar-menu :deep(.el-menu-item:hover),
.sidebar-menu :deep(.el-sub-menu__title:hover) {
  color: var(--color-surface);
}

.sidebar-menu :deep(.el-sub-menu .el-menu-item) {
  min-width: 0;
  padding-left: 48px;
}
</style>
