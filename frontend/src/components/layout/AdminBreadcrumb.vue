<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()

const breadcrumbs = computed(() => {
  const items = route.matched
    .map((record) => {
      const label = record.meta.breadcrumb ?? record.meta.title
      return typeof label === 'string' ? label : ''
    })
    .filter(Boolean)

  return items.filter((item, index) => item !== items[index - 1])
})
</script>

<template>
  <el-breadcrumb separator="/">
    <el-breadcrumb-item v-for="(item, index) in breadcrumbs" :key="`${item}-${index}`">
      {{ item }}
    </el-breadcrumb-item>
  </el-breadcrumb>
</template>

<style scoped>
:deep(.el-breadcrumb) {
  min-width: 0;
  overflow: hidden;
  white-space: nowrap;
}

:deep(.el-breadcrumb__item:last-child .el-breadcrumb__inner) {
  color: var(--color-text-primary);
  font-weight: var(--font-weight-semibold);
}

:deep(.el-breadcrumb__inner) {
  color: var(--color-text-secondary);
}
</style>