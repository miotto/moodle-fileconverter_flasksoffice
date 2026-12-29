ABOUT
==========
This is a tool that enables Moodle to use a separat Linux server with
LibreOffice for converting documents. For example, this is useful in
assignment submissions. In combination with a Linux Ubuntu server with
LibreOffice, submitted text documents, spreadsheets, and presentations
are automatically converted to PDF to simplify the grading workflow.

The current version of the plugin uses the [FastAPI LibreOffice rest server](https://github.com/miotto/server_fileconverter_fastapisoffice) on a Linux system, though the [Flask LibreOffice rest server](https://github.com/miotto/server_fileconverter_flasksoffice) is still supported. The installation and configuration of both REST servers are described in their respective repositories.

It is based on the Google Drive document converter plugin.

This module may be distributed under the terms of the General Public License
(see http://www.gnu.org/licenses/gpl.txt for details)

:robot: AI Assistance
==========

This software was developed with the help of **Google AI (Gemini)**, which assisted with:
- Code generation and refactoring
- Debugging and performance optimization
- Drafting documentation

All generated code has been manually reviewed, tested, and verified.

PURPOSE
==========
An alternative document conversion plugin that makes use of Flask and LibreOffice.

INSTALLATION
==========
The Flask rest server document converter follows the standard installation procedure of file converters.

1. Create folder \<path to your moodle dir\>/files/converter/flasksoffice.
2. Extract files from downloaded archive to the created folder.
3. In Moodle: Visit Site administration -> PlugIns -> Additional Plugins -> Flask soffice -> Settings
4. Enter the URL of your Flask Server runnig soffice
5. Optional: To test plugin working properly: Click on "Test this converter is working properly." This will check the plugin. On the next page click on "Test document conversion" this will test a document conversion. If everything works properly a test PDF document is created/opened.

ENABLING THE CONVERTER
==========
Visit Site administration ► Plugins ► Document converters ► Manage document converters to enable the plugin

You will need to ensure that it is:

1. Defaults to using a [FastAPI LibreOffice rest server](https://github.com/miotto/server_fileconverter_fastapisoffice). Alternatively, the older [Flask LibreOffice rest server](https://github.com/miotto/server_fileconverter_flasksoffice) can still be used.
2. Working by using the 'Test this converter is working properly' link on the settings page.
