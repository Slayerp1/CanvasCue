const fs = require('fs');
let content = fs.readFileSync('platform/resources/js/pages/projects/show.tsx', 'utf8');

// Add import
if (!content.includes('import { ProjectSettingsDialog }')) {
    content = content.replace(
        "import { MoveCanvasDialog } from '@/components/move-canvas-dialog';",
        "import { MoveCanvasDialog } from '@/components/move-canvas-dialog';\nimport { ProjectSettingsDialog } from '@/components/project-settings-dialog';"
    );
}

// Replace the modal component with ProjectSettingsDialog
content = content.replace(
    /\{\/\* Project Settings Modal \*\/\}[\s\S]+?(?=\{\/\* Delete Project Confirmation Dialog \*\/\}|\{\/\* Delete Project)/m,
    `{/* Project Settings Dialog */}
            <ProjectSettingsDialog
                project={project}
                open={isProjectSettingsOpen}
                onClose={() => setIsProjectSettingsOpen(false)}
            />\n\n            `
);

// Replace button onClick that opens settings
content = content.replace(
    /onClick=\{\(\) => \{\n\s*handleSetSettingsTab\('edit'\);\n\s*handleSetSelectedCanvasId\(null\);\n\s*setIsProjectSettingsOpen\(true\);\n\s*\}\}/g,
    "onClick={() => setIsProjectSettingsOpen(true)}"
);

// Also replace handleSetSettingsOpen with setIsProjectSettingsOpen where it opens the modal
content = content.replace(/handleSetSettingsOpen\(true\)/g, 'setIsProjectSettingsOpen(true)');
content = content.replace(/handleSetSettingsOpen\(false\)/g, 'setIsProjectSettingsOpen(false)');

fs.writeFileSync('platform/resources/js/pages/projects/show.tsx', content);
