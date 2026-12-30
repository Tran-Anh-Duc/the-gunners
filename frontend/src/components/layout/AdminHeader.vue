<script setup lang="ts">
import { Expand, Fold, Menu } from '@element-plus/icons-vue'
import { useAuthStore } from '@/stores/auth.store'
import { computed } from 'vue'
import AdminBreadcrumb from './AdminBreadcrumb.vue'

const props = defineProps<{
  isMobile: boolean
  sidebarCollapsed: boolean
}>()

const emit = defineEmits<{
  (e: 'open-drawer'): void
  (e: 'toggle-sidebar'): void
}>()

const authStore = useAuthStore()
const userLabel = computed(() => {
  return authStore.user?.name || authStore.user?.email || 'Tài khoản'
})

const handleLogout = () => {
  authStore.logout()
}
</script>

<template>
  <div class="header">
    <div class="header-left">
      <el-button
        v-if="isMobile"
        class="header-icon-button"
        :icon="Menu"
        text
        aria-label="Mở menu"
        @click="emit('open-drawer')"
      />
      <el-button
        v-else
        class="header-icon-button"
        :icon="props.sidebarCollapsed ? Expand : Fold"
        text
        :aria-label="props.sidebarCollapsed ? 'Mở rộng sidebar' : 'Thu gọn sidebar'"
        @click="emit('toggle-sidebar')"
      />
      <AdminBreadcrumb />
    </div>

    <div class="header-right">
      <div class="user-profile" :title="userLabel">
        <el-avatar :size="32">{{ userLabel.charAt(0).toUpperCase() }}</el-avatar>
        <span class="user-profile__name">{{ userLabel }}</span>
      </div>
      <el-button class="logout-button" type="danger" @click="handleLogout">
        Logout / Đăng xuất
      </el-button>
    </div>
  </div>
</template>

<style scoped>
.header {
  height: 100%;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-4);
  padding: 0 var(--space-6);
  box-sizing: border-box;
  background: var(--color-surface);
}

.header-left {
  min-width: 0;
  display: flex;
  align-items: center;
  gap: var(--space-3);
}

.header-icon-button {
  flex: 0 0 auto;
  color: var(--color-text-primary);
  font-size: 20px;
}

.header-right {
  display: flex;
  align-items: center;
  gap: var(--space-4);
}

.user-profile {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  min-width: 0;
  color: var(--color-text-primary);
  font-weight: var(--font-weight-semibold);
}

.user-profile__name {
  max-width: 180px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.logout-button {
  --el-button-text-color: var(--color-surface);
  --el-button-hover-text-color: var(--color-surface);
  color: var(--color-surface);
}

@media (max-width: 768px) {
  .header {
    padding: 0 var(--space-4);
  }

  .header-right {
    gap: var(--space-2);
  }

  .user-profile__name {
    display: none;
  }
}
</style>
