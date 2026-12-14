# TSAPER SHOP --- DevOps Implementation Report

**Individual DevOps Project**\
**Course:** ITLDO801 -- Development Operations\
**Student:** MASENGESHO Pacifique\
**Registration Number:** 26RP00185\
**Class:** L8 Y4 IT (IT B-tech)\
**Project:** TSAPER SHOP\
**Submission date:** 15 December 2026

------------------------------------------------------------------------

## 1. Project Overview

TSAPER SHOP is a responsive e-commerce web application for fashion
products and cosmetics. Customers can browse product categories, view
product details, add items to a shopping cart and submit orders. The
storefront supports English and Kinyarwanda.

The purpose of this individual DevOps project is to apply DevOps
practices to the application's software delivery lifecycle: planning,
source-code management, container image building, automated pipeline
execution, security dependency checks, deployment and monitoring.

The implementation uses Jira for project planning, Git and GitHub for
source-code management, Jenkins for pipeline automation, Docker for
containerization, Docker Hub for image storage, and a Linux-based
Spaceship/cPanel hosting environment for the live website.

## 2. Project Resources

  ----------------------------------------------------------------------------------------------------
  Resource                            Link
  ----------------------------------- ----------------------------------------------------------------
  Live application                    <https://tsapershop.cypadi.com/>

  GitHub source repository            <https://github.com/pabon25/TSAPERSHOP>

  Docker Hub repository               <https://hub.docker.com/r/bleccy25/tsapershop>

  ----------------------------------------------------------------------------------------------------

The Word document submitted with this report contains the practical
screenshots and implementation evidence for the project.

## 3. Application Technology Stack

The repository and Docker configuration identify the following
application technologies:

-   **PHP 8.3** for server-side application logic.
-   **Apache HTTP Server** as the web server.
-   **SQLite** for application data storage through PHP PDO SQLite.
-   **HTML, CSS and JavaScript** for the user interface and client-side
    behaviour.
-   **Composer** for PHP dependency management.
-   **Node.js/npm** for the JavaScript package dependencies included in
    the repository.
-   **Docker** for packaging the application and its runtime
    dependencies.

The Dockerfile uses a Composer dependency stage and a PHP 8.3 Apache
runtime stage. It installs the PDO SQLite extension, enables Apache URL
rewriting and exposes port 80.

## 4. DevOps Tools and Their Responsibilities

  -----------------------------------------------------------------------
  Tool                                Responsibility in this project
  ----------------------------------- -----------------------------------
  Jira                                Planning project requirements,
                                      tasks, sprint activities and
                                      progress.

  Git                                 Tracking source-code changes and
                                      supporting branches and commits.

  GitHub                              Hosting the source repository, pull
                                      requests and code review.

  Jenkins                             Automating source checkout,
                                      pipeline stages, dependency audits,
                                      image building and deployment.

  Docker                              Building a consistent application
                                      image.

  Docker Hub                          Hosting the project's Docker image
                                      repository.

  SSH/SCP                             Securely transferring the
                                      deployment package to the hosting
                                      server.

  Spaceship/cPanel hosting            Hosting the live application.

  Prometheus, Grafana and cAdvisor    Monitoring technologies
                                      demonstrated in the submitted
                                      evidence.
  -----------------------------------------------------------------------

## 5. DevOps Workflow and Implementation

### 5.1 Plan --- Jira

Jira was used to organize the project and track the work required to
implement TSAPER SHOP and its DevOps pipeline.

The planning activities included:

1.  Creating and configuring the TSAPERSHOP Jira project/space.
2.  Configuring work types and workflow statuses.
3.  Connecting the project with the GitHub repository.
4.  Creating implementation tasks.
5.  Organizing tasks into a sprint and scheduling the work.
6.  Using the task board to follow progress.

This planning stage helped divide the project into manageable activities
and track work from development through deployment.

### 5.2 Code --- Git and GitHub

Git was used for source-code version control, while GitHub hosted the
TSAPERSHOP repository.

Repository: [pabon25/TSAPERSHOP](https://github.com/pabon25/TSAPERSHOP)

The implementation activities included:

1.  Creating the GitHub repository.
2.  Cloning the repository into the local development environment.
3.  Developing the application using PHP, SQLite, JavaScript, HTML and
    CSS.
4.  Committing changes and pushing them to GitHub.
5.  Using Jira task references in commit messages (Smart Commit
    workflow).
6.  Creating a separate branch for changes.
7.  Opening a pull request, reviewing the changes and merging approved
    changes into the main branch.

The pull-request workflow provides a review point before changes are
merged into the main branch monitored by Jenkins.

### 5.3 Build --- Docker

Docker was introduced to package the application and its runtime
requirements into a reproducible image.

The repository contains a `Dockerfile` and `.dockerignore`.

The Dockerfile:

-   Uses Composer to install production PHP dependencies.
-   Uses the `php:8.3-apache` runtime image.
-   Installs the SQLite development library and PHP PDO SQLite
    extension.
-   Enables Apache URL rewriting.
-   Copies the application and Composer vendor dependencies into the
    image.
-   Creates storage and uploads directories.
-   Declares persistent volumes for application storage and uploads.
-   Exposes port 80.

The image can be built from the repository root with:

``` bash
docker build -t tsapershop:latest .
```
The image can be pulled from online repository using:

``` bash
docker pull bleccy25/tsapershop:latest
```

A local image can be inspected with:

``` bash
docker images tsapershop
```

The project evidence documents creating a container and testing the
application locally on port 8050. The exact host-to-container port
mapping should be taken from the Docker run command used during
implementation.

### 5.4 Test --- Automated Pipeline Checks

Jenkins contains a `Test` stage. In the currently committed Jenkinsfile,
this stage prints messages indicating that application tests are running
and completed. It does not yet execute functional test cases.

The Jenkinsfile also contains a separate `Security Testing` stage that
runs:

``` bash
composer audit --locked
npm audit
```

These commands check the locked Composer and npm dependencies for
reported security vulnerabilities.

**Testing status:** Dependency security audit commands are configured in
the pipeline. Functional application tests are not yet implemented in
the committed `Test` stage. Therefore, the pipeline's successful
completion should not be described as proof that automated functional
tests passed.

The submitted Word document contains screenshots of the Jenkins pipeline
and the practical testing activities.

### 5.5 Continuous Integration --- Jenkins

Jenkins is used to automate the integration and delivery workflow when
changes are pushed to GitHub.

The repository contains a `Jenkinsfile` defining a declarative pipeline.
It uses source-control polling:

``` groovy
triggers {
    pollSCM('H/2 * * * *')
}
```

This configures Jenkins to check the source repository approximately
every two minutes.

The pipeline includes these stages:

1.  **Checkout:** Retrieves source code using `checkout scm`.
2.  **Test:** Runs the currently defined application-test stage
    (placeholder messages).
3.  **Security Testing:** Executes Composer and npm dependency audits.
4.  **Build Docker Image:** Builds a Docker image tagged with the
    Jenkins build number.
5.  **Verify Docker Image:** Lists the generated image to verify that it
    exists locally.
6.  **Deploy to Spaceship:** Packages the application and transfers it
    to the live hosting environment.

The Jenkins pipeline also defines post-build actions to report
successful or failed execution and to indicate when pipeline execution
has finished.

### 5.6 Release --- Docker Image

Docker is used to create versioned application images.

The Jenkinsfile builds the image using the Jenkins build number:

``` bash
docker build -t tsapershop:<BUILD_NUMBER> .
```

The image is then inspected locally through the verification stage.

A Docker Hub repository is also available:

[bleccy25/tsapershop](https://hub.docker.com/r/bleccy25/tsapershop)

The practical evidence document includes screenshots of the Docker Hub
repository and image publishing activities.

**Implementation clarification:** The currently committed Jenkinsfile
builds and verifies a local Docker image. It does not contain a Docker
Hub login or image-push command. The Docker Hub publishing activity is
documented separately in the practical evidence and should not be
presented as an automated Jenkins pipeline stage.

### 5.7 Deploy --- Live Hosting Environment

The application is deployed to the live domain:

<https://tsapershop.cypadi.com/>

The Jenkins deployment stage uses SSH credentials stored in Jenkins. It
creates a ZIP package while excluding files such as `.git`, environment
files, `node_modules` and the ZIP itself.

The deployment process then:

1.  Prepares SSH key permissions for the Jenkins execution account.
2.  Creates the deployment ZIP archive.
3.  Transfers the archive to the remote hosting directory using SCP.
4.  Connects to the server using SSH.
5.  Extracts the application files into the deployment directory.
6.  Removes the temporary deployment archive.
7.  Reports deployment success or failure in the pipeline output.

The committed Jenkinsfile therefore implements source-package deployment
to the Spaceship/cPanel hosting directory. Although Docker is used to
build an application image, this deployment stage does not start or
update a Docker container on the live server.

The practical evidence document includes screenshots of DNS
configuration, SSH key configuration, Jenkins credentials, file
transfer, deployment output and the live website.

### 5.8 Operate and Monitor

Monitoring is important after deployment because it helps identify
availability and resource-performance issues.

The submitted practical evidence includes:

-   Hosting monitoring statistics.
-   cAdvisor resource-usage monitoring.
-   Grafana dashboards with Prometheus metrics.

These tools support observation of server/container resource usage and
performance.

The Word document provides screenshots for the monitoring activities.
The repository's Jenkinsfile does not configure Prometheus, Grafana or
cAdvisor, so these should be treated as a separate monitoring setup
rather than stages of the Jenkins pipeline.

## 6. CI/CD Pipeline Summary

The implemented delivery flow can be summarized as follows:

``` text
Jira Planning
     |
     v
Developer changes source code
     |
     v
Git commit and push to GitHub
     |
     v
Jenkins checks repository (approximately every 2 minutes)
     |
     v
Checkout source code
     |
     v
Application test stage
     |
     v
Composer and npm security audits
     |
     v
Build Docker image
     |
     v
Verify local Docker image
     |
     v
Create deployment ZIP package
     |
     v
Transfer package using SCP/SSH
     |
     v
Extract files on Spaceship hosting
     |
     v
Live TSAPER SHOP application
     |
     v
Operate and monitor
```

The Docker Hub image repository is part of the project's
image-publishing workflow. The current Jenkinsfile does not
automatically push the image to Docker Hub.

## 7. Change and Deployment Verification

A change was made on a separate Git branch to demonstrate the
source-code management and delivery process.

The practical workflow documented in the evidence file was:

1.  Make a change to the application.
2.  Create and switch to a separate Git branch.
3.  Commit and push the change.
4.  Open a pull request on GitHub.
5.  Review the proposed changes.
6.  Merge the pull request when the review is satisfactory.
7.  Allow Jenkins to detect the updated repository.
8.  Inspect the Jenkins build and deployment console output.
9.  Open the live website and verify that the updated content is
    visible.

This demonstrates the relationship between source-code changes,
repository management, Jenkins pipeline execution and the deployed
application.

## 8. Testing and Evidence

The practical implementation evidence is provided in the accompanying
Word document:

**MASENGESHO Pacifique 26RP00185 DEVOPS.docx**

The document contains screenshots covering the following areas:

  -----------------------------------------------------------------------
  Evidence area                       What the screenshots demonstrate
  ----------------------------------- -----------------------------------
  Jira planning                       Project configuration, tasks,
                                      sprint and task board.

  Git and GitHub                      Repository creation, cloning, code
                                      development and commits.

  Smart Commit                        Linking commit activity with Jira
                                      tasks.

  Docker                              Dockerfile configuration, image
                                      building and container execution.

  Docker Hub                          Repository creation and image
                                      publishing activity.

  Jenkins                             Pipeline configuration, source
                                      polling and console output.

  Security checks                     Jenkins dependency-audit stage
                                      configuration and execution
                                      evidence.

  Deployment                          DNS, SSH credentials, file transfer
                                      and deployment output.

  Live application                    Access to TSAPER SHOP after
                                      deployment.

  Change verification                 Branch creation, pull request,
                                      review, merge and updated live
                                      content.

  Monitoring                          Hosting statistics, cAdvisor and
                                      Grafana/Prometheus screenshots.
  -----------------------------------------------------------------------

### Test result interpretation

The evidence should be interpreted according to what was actually
executed:

-   The live website is publicly accessible.
-   The Jenkinsfile contains source checkout, dependency-audit, Docker
    build/image verification and SSH/SCP deployment stages.
-   The functional application-test stage is currently a placeholder.
-   Security audit results should be reported using the actual Jenkins
    console output.
-   The change-verification screenshots demonstrate the documented
    pull-request and deployment workflow.
-   Monitoring screenshots provide practical monitoring evidence, but do
    not by themselves establish a fully automated monitoring integration
    with Jenkins.

## 9. Security and Configuration Considerations

The implementation uses Jenkins-managed SSH credentials rather than
placing the private deployment key directly in the deployment commands.

The deployment packaging command excludes environment files and Git
metadata. This helps prevent accidental transfer of sensitive
configuration and unnecessary repository data.

Additional recommended practices include:

-   Keep `.env` files, private keys, passwords and tokens out of Git.
-   Use Jenkins credentials for deployment secrets.
-   Restrict SSH access to authorized users.
-   Keep PHP, Composer and npm dependencies updated.
-   Review Composer and npm audit findings before release.
-   Back up the SQLite database and uploaded product images.
-   Use persistent storage for database and uploaded files.
-   Avoid exposing database files or administrative credentials
    publicly.
-   Use HTTPS for public application access.

## 10. Challenges and Lessons Learned

The project demonstrates several practical DevOps concepts:

1.  **Version control:** Branching and pull requests help control and
    review source-code changes.
2.  **Automation:** Jenkins reduces repetitive manual work by checking
    the repository and executing pipeline stages.
3.  **Containerization:** Docker packages the application with its
    runtime requirements.
4.  **Security:** Dependency auditing helps identify known
    vulnerabilities in project dependencies.
5.  **Deployment:** SSH and SCP provide a repeatable way to transfer
    application files to the live hosting environment.
6.  **Monitoring:** Hosting statistics and monitoring tools help observe
    application infrastructure after deployment.

The implementation also identifies opportunities for improvement,
particularly adding executable functional tests, automating Docker Hub
image publishing, and integrating monitoring configuration and alerting
into a documented operational process.

## 11. Conclusion

The TSAPER SHOP project applies DevOps practices to a real, publicly
accessible e-commerce application. Jira was used for planning, Git and
GitHub for source-code management, Docker for container image creation,
and Jenkins for automating source checkout, dependency security checks,
image building and deployment to the live hosting environment.

The project also demonstrates change management through Git branches and
pull requests, as well as operational monitoring evidence using hosting
statistics, cAdvisor and Grafana/Prometheus.

The implementation provides a practical foundation for continuous
integration and delivery. Further improvements, including executable
functional tests and automated Docker Hub publishing, can strengthen the
pipeline and increase the level of automation.

## 12. References and Project Links

-   **Live application:** https://tsapershop.cypadi.com/
-   **GitHub repository:** https://github.com/pabon25/TSAPERSHOP
-   **Docker Hub repository:**
   [https://hub.docker.com/r/bleccy25/tsapershop](https://hub.docker.com/r/bleccy25/tsapershop)
-   **Jenkins pipeline definition:** `Jenkinsfile` in the GitHub
    repository.
-   **Docker build definition:** `Dockerfile` in the GitHub repository.
-   **Practical implementation evidence:** Accompanying Word document
    submitted with this report.

------------------------------------------------------------------------

**Prepared by:** MASENGESHO Pacifique\
**Registration Number:** 26RP00185\
**Course:** ITLDO801 -- Development Operations
