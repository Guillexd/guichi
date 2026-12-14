import { inject } from "vue";
export const workspaceKey = Symbol("restaurant.workspace");
export const useWorkspace = () => inject(workspaceKey);
