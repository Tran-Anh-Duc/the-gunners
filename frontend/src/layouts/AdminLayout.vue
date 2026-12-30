<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import AdminSidebar from '@/components/layout/AdminSidebar.vue'
import AdminHeader from '@/components/layout/AdminHeader.vue'

const drawerVisible = ref(false)
const sidebarCollapsed = ref(false)
const windowWidth = ref(window.innerWidth)
const currentYear = new Date().getFullYear()

const isMobile = computed(() => windowWidth.value < 768)
const sidebarWidth = computed(() => (sidebarCollapsed.value ? '80px' : '240px'))

const handleResize = () => {
  windowWidth.value = window.innerWidth

  if (windowWidth.value >= 768) {
    drawerVisible.value = false
  }
}

const toggleSidebar = () => {
  sidebarCollapsed.value = !sidebarCollapsed.value
}

const openDrawer = () => {
  drawerVisible.value = true
}

onMounted(() => {
  window.addEventListener('resize', handleResize)
})

onBeforeUnmount(() => {
  window.removeEventListener('resize', handleResize)
})
</script>

<template>
  <el-container class="layout-container">
    <el-aside
      v-if="!isMobile"
      :width="sidebarWidth"
      class="layout-aside"
      :class="{ 'layout-aside--collapsed': sidebarCollapsed }"
    >
      <AdminSidebar :collapsed="sidebarCollapsed" />
    </el-aside>

    <el-container class="layout-content-container">
      <el-header class="layout-header">
        <AdminHeader
          :is-mobile="isMobile"
          :sidebar-collapsed="sidebarCollapsed"
          @toggle-sidebar="toggleSidebar"
          @open-drawer="openDrawer"
        />
      </el-header>

      <el-main class="layout-main">
        <router-view />
      </el-main>

      <el-footer v-if="!isMobile" class="layout-footer">
        <div class="layout-footer__content">
          <span>© {{ currentYear }} The Gunners Inventory SaaS</span>
          <span class="layout-footer__secondary">Quản lý kho và tồn kho</span>
        </div>
      </el-footer>
    </el-container>
  </el-container>

  <footer v-if="isMobile" class="layout-footer layout-footer--mobile">
    <div class="layout-footer__content">
      <span>© {{ currentYear }} The Gunners Inventory SaaS</span>
      <span class="layout-footer__secondary">Quản lý kho và tồn kho</span>
    </div>
  </footer>

  <el-drawer
    v-model="drawerVisible"
    direction="ltr"
    size="220px"
    :with-header="false"
  >
    <AdminSidebar :collapsed="false" @close="drawerVisible = false" />
  </el-drawer>
</template>

<style scoped>
.layout-container {
  min-height: 100vh;
  width: 100%;
}

.layout-content-container {
  min-width: 0;
  min-height: 100vh;
  display: flex;
  flex-direction: column;
}

.layout-aside {
  overflow: hidden;
  background: var(--color-sidebar);
  transition: width 180ms ease;
}

.layout-header {
  padding: 0;
  height: 60px;
  border-bottom: 1px solid var(--color-border);
  background: var(--color-surface);
}

.layout-main {
  flex: 1;
  min-width: 0;
  overflow-x: hidden;
  background: var(--color-background);
  padding: var(--space-6);
}

.layout-footer {
  height: auto;
  min-height: 56px;
  padding: 0 var(--space-6);
  border-top: 1px solid var(--color-border);
  background: var(--color-surface);
}

.layout-footer__content {
  display: flex;
  min-height: 56px;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-4);
  color: var(--color-text-secondary);
  font-size: var(--font-size-caption);
}

.layout-footer__secondary {
  color: var(--color-text-disabled);
}

.layout-footer--mobile {
  position: fixed;
  right: 0;
  bottom: 0;
  left: 0;
  z-index: 20;
  width: 100%;
  box-shadow: 0 -4px 16px rgb(15 23 42 / 0.08);
}

.layout-aside--collapsed {
  width: 80px;
}

@media (max-width: 768px) {
  .layout-main {
    padding: var(--space-4);
    padding-bottom: calc(64px + var(--space-8));
  }

  .layout-footer {
    padding: 0 var(--space-4);
  }

  .layout-footer__content {
    min-height: 64px;
    align-items: flex-start;
    justify-content: center;
    flex-direction: column;
    gap: var(--space-1);
  }
}

:deep(.el-drawer__body) {
  padding: 0;
  overflow-y: auto;
}
</style>
