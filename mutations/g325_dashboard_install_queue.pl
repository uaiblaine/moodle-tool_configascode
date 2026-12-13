# Installing the site no longer queues the initial Dashboard.
s~        \\core\\task\\manager::queue_adhoc_task\(new \\tool_configascode\\task\\apply_initial_dashboard_task\(\), true\);\n~~;
