<template>
	<div class="app-table__scroll">
		<el-table
			:data="data"
			:fit="true"
			border
			stripe
			class="app-table__table"
			v-loading="loading"
		>
			<template v-for="(col, index) in columns" :key="getColumnKey(index)">
				<el-table-column
					:prop="col.type === 'actions' ? undefined : col.prop"
					:label="col.label"
					:width="col.type === 'actions' ? col.width || 180 : col.width"
					:min-width="col.minWidth"
					:align="col.align || (col.type === 'actions' ? 'center' : 'left')"
					:fixed="col.fixed"
				>
					<template #default="{ row, $index }">
						<slot
							v-if="hasCellSlot(index)"
							:name="getCellSlotName(index)"
							:row="row"
							:value="getCellValue(row, col)"
							:column="col"
							:index="$index"
						/>
						<div v-else-if="col.type === 'actions'" class="app-table__actions">
							<el-button
								v-for="action in col.actions"
								:key="action.key"
								link
								:type="action.type || 'primary'"
								@click="handleAction(action.key, row)"
							>
								{{ action.label }}
							</el-button>
						</div>
						<span v-else>{{ formatCellValue(row, col, $index) }}</span>
					</template>
				</el-table-column>
			</template>

			<template #empty>
				<slot name="empty">Không có dữ liệu</slot>
			</template>
		</el-table>
	</div>
	<div v-if="pagination" class="app-table__pagination">
		<el-pagination
			background
			layout="prev, pager, next"
			:total="pagination.total"
			:current-page="pagination.page"
			:page-size="pagination.pageSize"
			@current-change="handlePageChange"
		/>
	</div>
</template>

<script setup lang="ts">
import { computed, useSlots } from 'vue'
import type { Pagination } from '@/types/pagination'
import type { TableCellValue, TableColumn } from '@/types/table'

type Props = {
	data: object[]
	columns: TableColumn[]
	loading?: boolean
	pagination?: Pagination
}

const props = defineProps<Props>()

const emit = defineEmits<{
	(e: 'action', payload: { key: string; row: Record<string, any> }): void
	(e: 'page-change', page: number): void
}>()

const slots = useSlots()

const columnKeys = computed(() => {
	const occurrences = new Map<string, number>()

	return props.columns.map((column, index) => {
		const baseKey =
			column.key ||
			column.prop ||
			(column.type === 'actions' ? 'actions' : column.label || `column-${index}`)
		const occurrence = occurrences.get(baseKey) || 0

		occurrences.set(baseKey, occurrence + 1)

		return occurrence === 0 ? baseKey : `${baseKey}-${occurrence}`
	})
})

const getColumnKey = (index: number) => columnKeys.value[index] || `column-${index}`
const getCellSlotName = (index: number) => `cell-${getColumnKey(index)}`
const hasCellSlot = (index: number) => Boolean(slots[getCellSlotName(index)])

const getCellValue = (row: object, column: TableColumn): unknown => {
	if (!column.prop) {
		return undefined
	}

	return (row as Record<string, unknown>)[column.prop]
}

const normalizeCellValue = (value: unknown): TableCellValue => {
	if (value === null || value === undefined) {
		return ''
	}

	if (typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean') {
		return value
	}

	return String(value)
}

const formatCellValue = (row: object, column: TableColumn, index: number): TableCellValue => {
	const cellValue = getCellValue(row, column)
	const formattedValue = column.formatter
		? column.formatter(row, column, cellValue, index)
		: cellValue

	return normalizeCellValue(formattedValue)
}

const handlePageChange = (page: number) => {
	emit('page-change', page)
}

const handleAction = (key: string, row: Record<string, any>) => {
	emit('action', { key, row })
}
</script>

<style scoped>
.app-table__scroll {
	width: 100%;
	overflow-x: auto;
	border-radius: var(--radius-card);
}

.app-table__table {
	width: 100%;
	min-width: 100%;
}

.app-table__table :deep(.el-table__inner-wrapper::before) {
	background-color: var(--color-border);
}

.app-table__table :deep(.el-table__header-wrapper th.el-table__cell) {
	height: 44px;
	padding: var(--space-3) var(--space-4);
	background-color: var(--color-background);
	color: var(--color-text-secondary);
	font-size: var(--font-size-table-header);
	font-weight: var(--font-weight-semibold);
	line-height: 1.35;
}

.app-table__table :deep(.el-table__body-wrapper td.el-table__cell) {
	height: 52px;
	padding: var(--space-3) var(--space-4);
	color: var(--color-text-primary);
	font-size: var(--font-size-body);
	line-height: 1.4;
	border-bottom-color: var(--color-border-subtle);
}

.app-table__table :deep(.el-table__body tr > td.el-table__cell) {
	background-color: var(--color-surface);
}

.app-table__table :deep(.el-table__body tr:hover > td.el-table__cell) {
	background-color: var(--color-primary-subtle);
}

.app-table__table :deep(.el-table__empty-text) {
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
}

.app-table__table :deep(.el-table__cell) {
	border-right-color: var(--color-border-subtle);
}

.app-table__actions {
	display: flex;
	flex-wrap: wrap;
	justify-content: center;
	gap: var(--space-2);
}

.app-table__actions :deep(.el-button) {
	margin-left: 0;
	padding: var(--space-1) var(--space-2);
	font-size: var(--font-size-caption);
}

.app-table__pagination {
	display: flex;
	justify-content: flex-end;
	margin-top: var(--space-4);
}

.app-table__pagination :deep(.el-pagination) {
	gap: var(--space-1);
	font-size: var(--font-size-caption);
}

.app-table__pagination :deep(.el-pagination button),
.app-table__pagination :deep(.el-pagination .el-pager li) {
	border-radius: var(--radius-input);
}

@media (max-width: 767px) {
	.app-table__pagination {
		justify-content: center;
	}
}
</style>
