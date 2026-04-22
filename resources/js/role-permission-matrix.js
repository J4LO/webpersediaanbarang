const toArray = (nodeList) => Array.from(nodeList);

const syncToggleState = (toggle, checkboxes) => {
    const total = checkboxes.length;
    const checkedCount = checkboxes.filter((checkbox) => checkbox.checked).length;

    toggle.checked = total > 0 && checkedCount === total;
    toggle.indeterminate = checkedCount > 0 && checkedCount < total;
};

export const initRolePermissionMatrix = () => {
    const matrix = document.querySelector('[data-permission-matrix]');
    if (!matrix) {
        return;
    }

    const permissions = toArray(matrix.querySelectorAll('.js-permission'));
    const actionToggles = toArray(matrix.querySelectorAll('.js-toggle-action'));
    const featureToggles = toArray(matrix.querySelectorAll('.js-toggle-feature'));

    const updateAllToggleStates = () => {
        actionToggles.forEach((toggle) => {
            const action = toggle.dataset.action;
            const actionPermissions = permissions.filter((permission) => permission.dataset.action === action);
            syncToggleState(toggle, actionPermissions);
        });

        featureToggles.forEach((toggle) => {
            const feature = toggle.dataset.feature;
            const featurePermissions = permissions.filter((permission) => permission.dataset.feature === feature);
            syncToggleState(toggle, featurePermissions);
        });
    };

    actionToggles.forEach((toggle) => {
        toggle.addEventListener('change', () => {
            const action = toggle.dataset.action;
            const actionPermissions = permissions.filter((permission) => permission.dataset.action === action);
            actionPermissions.forEach((permission) => {
                permission.checked = toggle.checked;
            });
            updateAllToggleStates();
        });
    });

    featureToggles.forEach((toggle) => {
        toggle.addEventListener('change', () => {
            const feature = toggle.dataset.feature;
            const featurePermissions = permissions.filter((permission) => permission.dataset.feature === feature);
            featurePermissions.forEach((permission) => {
                permission.checked = toggle.checked;
            });
            updateAllToggleStates();
        });
    });

    permissions.forEach((permission) => {
        permission.addEventListener('change', updateAllToggleStates);
    });

    updateAllToggleStates();
};
